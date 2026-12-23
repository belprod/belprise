<script lang="ts">
  import { api, ApiError } from '../../lib/api';
  import { userMessage } from '../../lib/errors';
  import { formatBytes, formatDate, formatLongDate, formatRelative, formatSeconds, formatSpeed, plural } from '../../lib/format';
  import { navigate } from '../../lib/router.svelte';
  import ConfirmDialog from '../components/ConfirmDialog.svelte';
  import ActionsMenu from '../components/ActionsMenu.svelte';
  import Drawer from '../components/Drawer.svelte';
  import Icon from '../components/Icon.svelte';
  import LinkPanel from '../components/LinkPanel.svelte';
  import PageHead from '../components/PageHead.svelte';
  import { current, readOnly } from '../current.svelte';
  import { isDemo } from '../session';
  import { daysLeft, downloadsLabel, expiresIn, SOON_DAYS, STATE_LABELS, STATE_PILLS } from '../transfers/format';
  import { defaultTitle, fromDrop, fromInput, MAX_FILES, merge, type PickedFile } from '../transfers/pick';
  import { transferUploads } from '../transfers/transferUploads.svelte';
  import type { Transfer } from '../types';

  /** null: new transfer */
  let { id }: { id: number | null } = $props();

  const uid = $props.id();
  const MESSAGE_LENGTH = 2000;

  let transfer = $state<Transfer | null>(null);
  let loadError = $state('');

  // New transfer
  let picked = $state<PickedFile[]>([]);
  let title = $state('');
  let message = $state('');
  let password = $state('');
  let dragging = $state(false);
  let preparing = $state<{ done: number; total: number } | null>(null);
  let formError = $state('');

  // Detail
  let editTitle = $state('');
  let editMessage = $state('');
  let saving = $state(false);
  let saved = $state(false);
  let actionError = $state('');
  let actionStatus = $state('');
  let confirmDelete = $state(false);
  let editing = $state(false);
  let resumeError = $state('');
  let resumeBusy = $state(false);

  const total = $derived(picked.reduce((sum, p) => sum + p.file.size, 0));
  const job = $derived(id === null ? null : transferUploads.jobFor(id));
  const running = $derived(job !== null && ['preparing', 'uploading', 'offline'].includes(job.state));
  const demo = $derived(isDemo(current.session));

  $effect(() => {
    if (id === null) return;
    void transferUploads.completed;
    load(id);
  });

  function load(transferId: number): void {
    api<Transfer>('GET', `/api/admin/transfers/${transferId}`)
      .then(fill)
      .catch((e) => (loadError = e instanceof ApiError && e.status === 404 ? 'Ce transfert n’existe pas.' : 'Chargement impossible.'));
  }

  function fill(loaded: Transfer): void {
    transfer = loaded;
    editTitle = loaded.title;
    editMessage = loaded.message;
  }

  function add(files: PickedFile[]): void {
    formError = '';
    const next = merge(picked, files);
    if (next.length > MAX_FILES) {
      formError = `Un transfert compte au plus ${MAX_FILES} fichiers.`;
      return;
    }
    picked = next;
  }

  async function onDrop(event: DragEvent, then: (files: PickedFile[]) => void): Promise<void> {
    event.preventDefault();
    dragging = false;
    if (event.dataTransfer) then(await fromDrop(event.dataTransfer));
  }

  function onPick(event: Event & { currentTarget: HTMLInputElement }, then: (files: PickedFile[]) => void): void {
    const files = event.currentTarget.files;
    if (files?.length) then(fromInput(files));
    event.currentTarget.value = '';
  }

  async function send(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    if (picked.length === 0) {
      formError = 'Ajoutez au moins un fichier.';
      return;
    }
    formError = '';
    preparing = { done: 0, total: picked.length };
    try {
      const created = await transferUploads.create(picked, { title: title.trim(), message, password }, (done, count) => (preparing = { done, total: count }));
      navigate(`/admin/transfers/${created.transferId}`, { replace: true });
    } catch (e) {
      formError = userMessage(e, 'Le transfert n’a pas pu être créé.');
      preparing = null;
    }
  }

  async function resume(files: PickedFile[]): Promise<void> {
    if (!transfer) return;
    resumeBusy = true;
    resumeError = '';
    try {
      const result = await transferUploads.resume(transfer, files);
      if (result.missing.length > 0) {
        resumeError = `Fichiers introuvables dans votre sélection : ${result.missing.slice(0, 5).join(', ')}${result.missing.length > 5 ? '…' : ''}. Choisissez les mêmes fichiers (ou le même dossier) que la première fois.`;
      }
    } catch (e) {
      resumeError = userMessage(e, 'La reprise n’a pas pu démarrer.');
    } finally {
      resumeBusy = false;
    }
  }

  async function saveText(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    if (!transfer) return;
    saving = true;
    saved = false;
    actionError = '';
    try {
      fill(await api<Transfer>('PATCH', `/api/admin/transfers/${transfer.id}`, { title: editTitle, message: editMessage }));
      editing = false;
      saved = true;
    } catch (e) {
      actionError = userMessage(e, 'Enregistrement impossible.');
    } finally {
      saving = false;
    }
  }

  async function extend(): Promise<void> {
    if (!transfer) return;
    actionError = '';
    actionStatus = '';
    try {
      fill(await api<Transfer>('POST', `/api/admin/transfers/${transfer.id}/extend`));
      actionStatus = `Disponible jusqu’au ${formatLongDate(transfer!.expiresAt!)}.`;
    } catch (e) {
      actionError = userMessage(e, 'Prolongation impossible.');
    }
  }

  async function remove(): Promise<void> {
    if (!transfer) return;
    if (job) {
      await transferUploads.cancel(job);
      transferUploads.dismiss(job);
    }
    const result = await api<Transfer | { deleted: true }>('DELETE', `/api/admin/transfers/${transfer.id}`);
    if ('deleted' in result) {
      navigate('/admin/transfers', { replace: true });
    } else {
      fill(result);
    }
  }
</script>

{#snippet picker(prefix: string, then: (files: PickedFile[]) => void, disabled: boolean)}
  <div class="pick-actions">
    <label class={['btn btn--small file-button', { 'file-button--off': disabled }]}>
      Choisir des fichiers
      <input class="visually-hidden" type="file" multiple {disabled} onchange={(e) => onPick(e, then)} id="{uid}-{prefix}-files" />
    </label>
    <label class={['btn btn--small file-button', { 'file-button--off': disabled }]}>
      Choisir un dossier
      <input class="visually-hidden" type="file" webkitdirectory {disabled} onchange={(e) => onPick(e, then)} id="{uid}-{prefix}-folder" />
    </label>
  </div>
{/snippet}

{#if id === null}
  <PageHead eyebrow="Transferts" title="Nouveau transfert" back={{ href: '/admin/transfers', label: 'Transferts' }} />
  {#if demo}
    <p class="panel__text">Dans la démo, aucun fichier ne peut être envoyé.</p>
  {:else}
    <form class="panels" onsubmit={send} novalidate>
      <section class="panel" aria-labelledby="{uid}-files-title">
        <h2 class="panel__title" id="{uid}-files-title">Fichiers</h2>
        <div
          class={['drop', { 'drop--over': dragging }]}
          role="group"
          aria-labelledby="{uid}-drop-text"
          ondragover={(e) => {
            if (e.dataTransfer?.types.includes('Files')) {
              e.preventDefault();
              dragging = true;
            }
          }}
          ondragleave={(e) => {
            if (e.currentTarget === e.target) dragging = false;
          }}
          ondrop={(e) => onDrop(e, add)}
        >
          <p class="drop__text" id="{uid}-drop-text">
            Glissez des fichiers ou des dossiers ici : tout type, l’arborescence des dossiers est conservée. {MAX_FILES} fichiers au plus.
          </p>
          {@render picker('new', add, preparing !== null)}
        </div>
        {#if picked.length}
          <ul class="files">
            {#each picked as p (p.path)}
              <li class="files__row">
                <span class="files__path mono">{p.path}</span>
                <span class="files__size">{formatBytes(p.file.size)}</span>
                <button
                  class="btn btn--small"
                  type="button"
                  disabled={preparing !== null}
                  aria-label="Retirer {p.path}"
                  onclick={() => (picked = picked.filter((x) => x !== p))}>Retirer</button
                >
              </li>
            {/each}
          </ul>
          <p class="panel__text">{plural(picked.length, 'fichier')} · {formatBytes(total)}</p>
        {/if}
      </section>

      <section class="panel" aria-labelledby="{uid}-details-title">
        <h2 class="panel__title" id="{uid}-details-title">Présentation</h2>
        <div class="form-grid">
          <div class="field">
            <label class="field__label" for="{uid}-title">Titre <span class="muted">(facultatif)</span></label>
            <input class="input" id="{uid}-title" maxlength="200" placeholder={defaultTitle(picked) || 'Le nom du premier fichier'} bind:value={title} />
          </div>
          <div class="field">
            <label class="field__label" for="{uid}-message">Message <span class="muted">(facultatif)</span></label>
            <textarea class="input textarea" id="{uid}-message" maxlength={MESSAGE_LENGTH} bind:value={message}></textarea>
            <p class="field__hint">Affiché sur la page de téléchargement, en texte simple.</p>
          </div>
          <div class="field">
            <label class="field__label" for="{uid}-password">Mot de passe <span class="muted">(facultatif)</span></label>
            <input class="input" id="{uid}-password" type="text" autocomplete="off" spellcheck="false" placeholder="Au moins 8 caractères" bind:value={password} />
          </div>
        </div>
        <p class="panel__text">
          Le lien s’affiche à la fin de l’envoi : transmettez-le par vos propres moyens. Il reste valable 30 jours, puis les fichiers sont effacés.
          Laissez cette page ouverte jusqu’à la fin de l’envoi.
        </p>
        {#if formError}<p class="form-error" role="alert">{formError}</p>{/if}
        <div class="form-actions">
          <button class="btn btn--primary" type="submit" disabled={preparing !== null || picked.length === 0}>
            {preparing ? `Préparation… ${preparing.done} / ${preparing.total}` : 'Envoyer'}
          </button>
        </div>
      </section>
    </form>
  {/if}
{:else if loadError}
  <PageHead eyebrow="Transferts" title="Transfert" back={{ href: '/admin/transfers', label: 'Transferts' }} />
  <p class="form-error" role="alert">{loadError}</p>
{:else if transfer === null}
  <p class="loading">Chargement…</p>
{:else}
  <PageHead
    eyebrow={`${plural(transfer.fileCount, 'fichier')} · ${formatBytes(transfer.size)} · par ${transfer.author.name}${transfer.sentAt ? ` · envoyé le ${formatDate(transfer.sentAt)}` : ''}`}
    title={transfer.title}
    crumbs={[{ href: '/admin/transfers', label: 'Transferts' }]}
  >
    {#snippet actions()}
      {#if !readOnly()}
        {#if transfer!.state === 'active' || transfer!.state === 'disabled'}
          <button class="btn" type="button" onclick={extend} title="Les fichiers restent disponibles 30 jours à partir d’aujourd’hui.">Repartir sur 30 jours</button>
        {/if}
        {#if transfer!.state !== 'expired' && transfer!.state !== 'deleted'}
          <button class="btn" type="button" onclick={() => (editing = true)}><Icon name="pencil" />Modifier</button>
        {/if}
        <ActionsMenu
          label="Plus d’actions sur le transfert"
          items={[
            {
              label: transfer!.state === 'uploading' ? 'Annuler ce transfert…' : transfer!.state === 'active' || transfer!.state === 'disabled' ? 'Supprimer maintenant…' : 'Effacer la trace…',
              danger: true,
              onSelect: () => (confirmDelete = true),
            },
          ]}
        />
      {/if}
    {/snippet}
    {#snippet below()}
      <div><span class="pill {STATE_PILLS[transfer!.state]}">{STATE_LABELS[transfer!.state]}</span></div>
    {/snippet}
  </PageHead>
  <p class="saved" role="status">{actionStatus}</p>
  {#if actionError}<p class="form-error" role="alert">{actionError}</p>{/if}

  {#if transfer.state === 'uploading'}
    <section class="panel" aria-labelledby="{uid}-upload-title">
      <h2 class="panel__title" id="{uid}-upload-title">Envoi</h2>
      {#if job}
        <div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow={Math.floor((job.sent / Math.max(1, job.size)) * 100)} aria-label="Envoi">
          <span style:width="{(job.sent / Math.max(1, job.size)) * 100}%"></span>
        </div>
        <p class="panel__text" role="status">
          {job.message}
          {#if running && job.speed > 0}· {formatSpeed(job.speed)}{#if job.eta !== null} · encore {formatSeconds(job.eta)}{/if}{/if}
        </p>
        <div class="form-actions">
          {#if running}
            <button class="btn btn--small" type="button" onclick={() => transferUploads.cancel(job)}>Interrompre</button>
          {:else if job.state === 'error'}
            <button class="btn btn--small btn--primary" type="button" onclick={() => transferUploads.retry(job)}>Reprendre</button>
          {/if}
        </div>
      {:else}
        <p class="panel__text">
          L’envoi a été interrompu ({formatBytes(transfer.files.reduce((s, f) => s + f.bytesReceived, 0))} reçus sur {formatBytes(transfer.size)}).
          Choisissez à nouveau les mêmes fichiers ou le même dossier pour le reprendre là où il s’est arrêté.
          Sans reprise, il est effacé 24 heures après son début.
        </p>
        {#if !demo}
          <div
            class={['drop can-edit', { 'drop--over': dragging }]}
            role="group"
            aria-label="Reprendre l’envoi"
            ondragover={(e) => {
              if (e.dataTransfer?.types.includes('Files')) {
                e.preventDefault();
                dragging = true;
              }
            }}
            ondragleave={(e) => {
              if (e.currentTarget === e.target) dragging = false;
            }}
            ondrop={(e) => onDrop(e, resume)}
          >
            {@render picker('resume', resume, resumeBusy)}
          </div>
        {/if}
        {#if resumeBusy}<p class="panel__text" role="status">Recherche des fichiers…</p>{/if}
        {#if resumeError}<p class="form-error" role="alert">{resumeError}</p>{/if}
      {/if}
    </section>
  {/if}


  {#if transfer.link}
    <LinkPanel
      bind:link={transfer.link}
      expiry={false}
      title="Lien de téléchargement"
      description="Copiez ce lien et envoyez-le à votre destinataire : il télécharge les fichiers sans compte. Aucun e-mail n’est envoyé par belprise."
    />
  {/if}

  <dl class="facts">
    {#if (transfer.state === 'active' || transfer.state === 'disabled') && transfer.expiresAt}
      <div class="fact">
        <dt>Échéance</dt>
        <dd>
          <strong>{formatLongDate(transfer.expiresAt)}</strong>
          <span class={['muted', { soon: daysLeft(transfer.expiresAt) < SOON_DAYS }]}>{expiresIn(transfer.expiresAt)}</span>
        </dd>
        <dd class="fact__hint">À l’échéance, les fichiers sont effacés et le lien affiche « Ce lien a expiré ».</dd>
      </div>
    {/if}
    {#if transfer.state === 'expired' || transfer.state === 'deleted'}
      <div class="fact">
        <dt>{transfer.state === 'expired' ? 'Expiré' : 'Supprimé'}</dt>
        <dd><strong>Fichiers effacés le {formatLongDate(transfer.erasedAt!)}</strong></dd>
        <dd class="fact__hint">
          Le lien affiche « Ce lien a expiré ».{#if transfer.traceUntil}{' '}Cette trace disparaît le {formatLongDate(transfer.traceUntil)}.{/if}
        </dd>
      </div>
    {/if}
    <div class="fact">
      <dt>Téléchargements</dt>
      <dd><strong>{downloadsLabel(transfer.downloads)}</strong>
        {#if transfer.firstDownloadAt}
          <span class="muted">
            premier {formatRelative(transfer.firstDownloadAt)}{#if transfer.lastDownloadAt && transfer.lastDownloadAt !== transfer.firstDownloadAt}{' '}· dernier {formatRelative(transfer.lastDownloadAt)}{/if}
          </span>
        {/if}
      </dd>
      <dd class="fact__hint">Un téléchargement repris après une coupure ne compte qu’une fois. Ni adresse IP ni appareil ne sont enregistrés.</dd>
    </div>
  </dl>

  {#if transfer.message}
    <blockquote class="message">{transfer.message}</blockquote>
  {/if}

  <Drawer bind:open={editing} title="Modifier le transfert">
    <form onsubmit={saveText} novalidate>
      <fieldset class="fieldset-contents" disabled={readOnly()}>
      <div class="form-grid">
        <div class="field">
          <label class="field__label" for="{uid}-edit-title">Titre</label>
          <input class="input" id="{uid}-edit-title" maxlength="200" bind:value={editTitle} />
        </div>
        <div class="field">
          <label class="field__label" for="{uid}-edit-message">Message</label>
          <textarea class="input textarea" id="{uid}-edit-message" maxlength={MESSAGE_LENGTH} bind:value={editMessage}></textarea>
        </div>
      </div>
      <div class="form-actions can-edit">
        <button class="btn btn--primary" type="submit" disabled={saving}>Enregistrer</button>
        <span class="saved" role="status">{saved ? 'Enregistré' : ''}</span>
      </div>
      </fieldset>
    </form>
  </Drawer>

  {#if transfer.files.length}
    <section class="files-panel" aria-labelledby="{uid}-list-title">
      <h2 class="panel__title" id="{uid}-list-title">Fichiers</h2>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Fichier</th><th>Poids</th><th>Téléch.</th><th>Dernier</th></tr></thead>
          <tbody>
            {#each transfer.files as file (file.id)}
              <tr>
                <td class="mono path">{file.path}</td>
                <td class="table__num">{formatBytes(file.size)}{#if !file.complete} <span class="muted">({Math.floor((file.bytesReceived / Math.max(1, file.size)) * 100)} %)</span>{/if}</td>
                <td class="table__num">{file.downloads}</td>
                <td class="muted">{file.lastDownloadAt ? formatRelative(file.lastDownloadAt) : '—'}</td>
              </tr>
            {/each}
          </tbody>
        </table>
      </div>
    </section>
  {/if}

  <ConfirmDialog
    bind:open={confirmDelete}
    title={transfer.state === 'uploading' ? 'Annuler ce transfert ?' : transfer.state === 'active' || transfer.state === 'disabled' ? 'Supprimer ce transfert maintenant ?' : 'Effacer la trace ?'}
    confirmLabel={transfer.state === 'expired' || transfer.state === 'deleted' ? 'Effacer' : 'Supprimer'}
    danger
    onConfirm={remove}
  >
    {#if transfer.state === 'uploading'}
      <p>Les fichiers déjà reçus sont effacés.</p>
    {:else if transfer.state === 'active' || transfer.state === 'disabled'}
      <p>Les fichiers sont effacés tout de suite et le lien affiche « Ce lien a expiré ». Cette action est définitive.</p>
    {:else}
      <p>Le transfert disparaît de la liste et son lien renvoie une page introuvable.</p>
    {/if}
  </ConfirmDialog>
{/if}

<style>
  .summary {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-bottom: 20px;
    color: var(--text-muted);
    font-size: 14px;
  }

  .drop {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 16px 18px;
    border: 1px dashed var(--border-strong);
    border-radius: var(--radius-lg);
    background: var(--surface-2);
  }

  .drop--over {
    border-style: solid;
    border-color: var(--accent);
    box-shadow: 0 0 0 1px var(--accent);
  }

  .drop__text {
    color: var(--text-muted);
    font-size: 13px;
  }

  .pick-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
  }

  .file-button {
    cursor: pointer;
  }

  .file-button:focus-within {
    box-shadow: var(--focus-ring);
  }

  .file-button--off {
    opacity: 0.5;
    cursor: not-allowed;
  }

  .files {
    display: flex;
    flex-direction: column;
    gap: 4px;
    max-height: 320px;
    margin: 0;
    padding: 0;
    overflow: auto;
    list-style: none;
  }

  .files__row {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: var(--hit);
    font-size: 13px;
  }

  .files__path {
    flex: 1;
    min-width: 0;
    overflow-wrap: anywhere;
  }

  .files__size {
    color: var(--text-muted);
    white-space: nowrap;
  }

  .progress {
    height: 6px;
    border-radius: 3px;
    background: var(--surface-3, var(--border));
    overflow: hidden;
  }

  .progress span {
    display: block;
    height: 100%;
    background: var(--accent);
    transition: width 0.3s ease;
  }

  .soon {
    color: color-mix(in srgb, var(--status-refused) var(--status-ink, 100%), var(--text));
    font-weight: 600;
  }

  .downloads {
    font-size: 24px;
    font-weight: 600;
  }

  .message {
    margin: 0;
    padding: 4px 0 4px 16px;
    border-left: 2px solid var(--border-strong);
    color: var(--text-soft);
    white-space: pre-wrap;
  }

  .facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 12px;
    margin: 0;
  }

  .fact {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 14px 16px;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
  }

  .fact dt {
    font-family: var(--font-mono);
    font-size: 11px;
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 0.06em;
  }

  .fact dd {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 4px 10px;
    margin: 0;
    font-size: 14px;
  }

  .fact strong {
    font-size: 16px;
  }

  .fact__hint {
    font-size: 12.5px !important;
    color: var(--text-muted);
  }

  .files-panel {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-top: 24px;
  }

  .path {
    overflow-wrap: anywhere;
  }

  @media (prefers-reduced-motion: reduce) {
    .progress span {
      transition: none;
    }
  }
</style>
