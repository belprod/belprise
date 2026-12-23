<script lang="ts">
  import { canDelete, current, readOnly } from '../current.svelte';
  import { isDemo } from '../session';
  import { api, ApiError, upload } from '../../lib/api';
  import { AA_TEXT, contrastRatio, formatRatio } from '../../lib/contrast';
  import { formatDate, plural } from '../../lib/format';
  import { followLink, navigate } from '../../lib/router.svelte';
  import ActionsMenu from '../components/ActionsMenu.svelte';
  import ClientLogo from '../components/ClientLogo.svelte';
  import ColorField from '../components/ColorField.svelte';
  import ConfirmDialog from '../components/ConfirmDialog.svelte';
  import LinkPanel from '../components/LinkPanel.svelte';
  import Drawer from '../components/Drawer.svelte';
  import DropImport from '../components/DropImport.svelte';
  import Icon from '../components/Icon.svelte';
  import PageHead from '../components/PageHead.svelte';
  import VideoCollection from '../components/VideoCollection.svelte';
  import ViewToggle from '../components/ViewToggle.svelte';
  import { readViewMode } from '../lists/viewMode';
  import type { Client, Project, Video } from '../types';

  /** null: creation page */
  let { id }: { id: number | null } = $props();

  const DEFAULTS = { bgColor: '#0a0a0b', textColor: '#fafafa', accentColor: '#e8515f' };

  let client = $state<Client | null>(null);
  let projects = $state<Project[]>([]);
  let loadError = $state('');

  let name = $state('');
  let welcomeText = $state('');
  let bgColor = $state(DEFAULTS.bgColor);
  let textColor = $state(DEFAULTS.textColor);
  let accentColor = $state(DEFAULTS.accentColor);
  let saving = $state(false);
  let saved = $state(false);
  let formError = $state('');
  let invalidField = $state('');

  let logoBusy = $state(false);
  let logoError = $state('');
  let confirmDelete = $state(false);
  let customizing = $state(false);
  let videos = $state<Video[]>([]);
  let mode = $state(readViewMode('client'));

  const todo = $derived(videos.reduce((n, v) => n + (v.todoCount ?? 0), 0));
  /** The client's videos grouped by project (3.3), archived projects last. */
  const groups = $derived(
    [...projects]
      .sort((a, b) => Number(a.archived) - Number(b.archived))
      .map((project) => ({ project, videos: videos.filter((v) => v.projectId === project.id) })),
  );

  const ratio = $derived(contrastRatio(textColor, bgColor));

  $effect(() => {
    if (id === null) return;
    const clientId = id;
    Promise.all([
      api<Client>('GET', `/api/admin/clients/${clientId}`),
      api<Project[]>('GET', `/api/admin/projects?client=${clientId}&archived=1`),
      api<Video[]>('GET', `/api/admin/videos?client=${clientId}&archived=1`),
    ])
      .then(([loaded, list, all]) => {
        fill(loaded);
        projects = list;
        videos = all;
      })
      .catch((e) => (loadError = e instanceof ApiError && e.status === 404 ? 'Ce client n’existe pas.' : 'Chargement impossible.'));
  });

  function fill(loaded: Client): void {
    client = loaded;
    name = loaded.name;
    welcomeText = loaded.welcomeText;
    bgColor = loaded.bgColor;
    textColor = loaded.textColor;
    accentColor = loaded.accentColor;
  }

  async function save(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    saving = true;
    saved = false;
    formError = '';
    invalidField = '';
    const body = { name, welcomeText, bgColor, textColor, accentColor };
    try {
      if (client === null) {
        const created = await api<Client>('POST', '/api/admin/clients', body);
        navigate(`/admin/clients/${created.id}`, { replace: true });
      } else {
        fill(await api<Client>('PATCH', `/api/admin/clients/${client.id}`, body));
        saved = true;
      }
    } catch (e) {
      formError = e instanceof ApiError ? e.message : 'Une erreur est survenue.';
      invalidField = e instanceof ApiError && typeof e.data.field === 'string' ? e.data.field : '';
    } finally {
      saving = false;
    }
  }

  async function uploadLogo(event: Event & { currentTarget: HTMLInputElement }): Promise<void> {
    const file = event.currentTarget.files?.[0];
    event.currentTarget.value = '';
    if (!file || client === null) return;
    logoBusy = true;
    logoError = '';
    const form = new FormData();
    form.append('logo', file);
    try {
      fill(await upload<Client>(`/api/admin/clients/${client.id}/logo`, form));
    } catch (e) {
      logoError = e instanceof ApiError ? e.message : 'Envoi impossible.';
    } finally {
      logoBusy = false;
    }
  }

  async function removeLogo(): Promise<void> {
    if (client === null) return;
    logoBusy = true;
    try {
      fill(await api<Client>('DELETE', `/api/admin/clients/${client.id}/logo`));
    } finally {
      logoBusy = false;
    }
  }

  function reload(): void {
    if (client === null) return;
    const clientId = client.id;
    Promise.all([
      api<Project[]>('GET', `/api/admin/projects?client=${clientId}&archived=1`),
      api<Video[]>('GET', `/api/admin/videos?client=${clientId}&archived=1`),
    ])
      .then(([list, all]) => {
        projects = list;
        videos = all;
      })
      .catch(() => {});
  }

  async function setArchived(archived: boolean): Promise<void> {
    if (client === null) return;
    fill(await api<Client>('PATCH', `/api/admin/clients/${client.id}`, { archived }));
  }

  async function remove(typed: string): Promise<void> {
    if (client === null) return;
    await api('DELETE', `/api/admin/clients/${client.id}`, { confirm: typed });
    navigate('/admin/clients', { replace: true });
  }
</script>

{#snippet settings()}
  <form class="settings" onsubmit={save} novalidate>
    <fieldset class="fieldset-contents" disabled={readOnly()}>
      <div class="form-grid">
        <div class="field">
          <label class="field__label" for="client-name">Nom</label>
          <input class="input" id="client-name" required maxlength="120" aria-invalid={invalidField === 'name'} bind:value={name} />
        </div>
        <div class="field">
          <label class="field__label" for="client-welcome">Texte d’accueil de l’espace client</label>
          <textarea class="input textarea" id="client-welcome" maxlength="2000" bind:value={welcomeText}></textarea>
        </div>
        <div class="colors">
          <ColorField label="Fond" bind:value={bgColor} />
          <ColorField label="Texte" bind:value={textColor} />
          <ColorField label="Accent" bind:value={accentColor} />
        </div>

        <div class="preview" style:background={bgColor} style:color={textColor} aria-hidden="true">
          <span class="preview__eyebrow">// N° 1042</span>
          <span class="preview__title">Film manifeste</span>
          <span class="preview__button" style:background={accentColor}>Valider cette version</span>
        </div>
        <p class={['contrast', { 'contrast--low': ratio < AA_TEXT }]}>
          {#if ratio < AA_TEXT}
            Contraste insuffisant entre le texte et le fond : {formatRatio(ratio)}, le minimum WCAG AA est 4,5:1.
          {:else}
            Contraste texte / fond : {formatRatio(ratio)} (WCAG AA respecté).
          {/if}
        </p>
      </div>

      {#if formError}
        <p class="form-error" role="alert">{formError}</p>
      {/if}
      <div class="form-actions can-edit">
        <button class="btn btn--primary" type="submit" disabled={saving}>{client ? 'Enregistrer' : 'Créer le client'}</button>
        {#if saved}<span class="saved" role="status">Enregistré</span>{/if}
      </div>
    </fieldset>
  </form>
{/snippet}

{#if loadError}
  <PageHead eyebrow="Client" title="Introuvable" back={{ href: '/admin/clients', label: 'Clients' }} />
  <p class="form-error" role="alert">{loadError}</p>
{:else if id !== null && client === null}
  <p class="loading">Chargement…</p>
{:else if client === null}
  <PageHead eyebrow="Clients" title="Nouveau client" back={{ href: '/admin/clients', label: 'Clients' }} />
  <div class="panel narrow">{@render settings()}</div>
{:else}
  <div class="client-head">
    <ClientLogo url={client.logoUrl} name={client.name} size="lg" />
    <div class="client-head__main">
      <PageHead
        eyebrow={`${plural(projects.length, 'projet')} · ${plural(videos.length, 'vidéo')}${todo ? ` · ${plural(todo, 'révision')} à faire` : ''}${client.archived ? ' · archivé' : ''}`}
        title={client.name}
        crumbs={[{ href: '/admin/clients', label: 'Clients' }]}
      >
        {#snippet actions()}
          {#if !readOnly()}
            <button class="btn" type="button" onclick={() => (customizing = true)}><Icon name="brush" />Personnaliser</button>
            <a class="btn" href="/admin/projects/new?client={client!.id}" onclick={followLink}><Icon name="plus" />Nouveau projet</a>
            <ActionsMenu
              label="Plus d’actions sur le client"
              items={[
                { label: client!.archived ? 'Désarchiver le client' : 'Archiver le client', onSelect: () => setArchived(!client!.archived) },
                ...(canDelete() ? [{ label: 'Supprimer le client…', danger: true, onSelect: () => (confirmDelete = true) }] : []),
              ]}
            />
          {:else}
            <button class="btn" type="button" onclick={() => (customizing = true)}><Icon name="brush" />Personnalisation</button>
          {/if}
        {/snippet}
      </PageHead>
    </div>
  </div>

  {#if client.link}
    <LinkPanel
      bind:link={client.link}
      title="Espace client"
      description="Tous les projets et vidéos du client, avec les droits du lien Client."
    />
  {/if}

  <section class="projects" aria-labelledby="projects-title">
    <div class="projects__head">
      <h2 class="section-title" id="projects-title">Projets</h2>
      {#if projects.length > 0}<ViewToggle bind:mode list="client" />{/if}
    </div>
    {#if projects.length === 0}
      <p class="muted">Aucun projet pour l’instant.</p>
    {/if}
    {#each groups as group (group.project.id)}
      <section class="project" aria-labelledby="project-{group.project.id}">
        <div class="project__head">
          <Icon name="folder" />
          <h3 class="project__name" id="project-{group.project.id}">
            <a href="/admin/projects/{group.project.id}" onclick={followLink}>{group.project.name}</a>
          </h3>
          <span class="muted">{plural(group.videos.length, 'vidéo')} · créé le {formatDate(group.project.createdAt)}</span>
          {#if group.project.archived}<span class="pill pill--off">Archivé</span>{/if}
        </div>
        {#if !group.project.archived}
          <DropImport projectId={group.project.id} onCreated={reload} />
        {/if}
        <VideoCollection videos={group.videos} {mode} context={false} empty="Aucune vidéo dans ce projet." onChanged={reload} />
      </section>
    {/each}
  </section>

  <Drawer bind:open={customizing} title="Personnaliser l’espace client">
    <section class="logo-section" aria-labelledby="logo-title">
      <h3 class="drawer-subtitle" id="logo-title">Logo</h3>
      <div class="logo-row">
        <ClientLogo url={client.logoUrl} name={client.name} size="lg" />
        <div class="logo-row__body">
          <p class="panel__text">SVG, PNG ou WebP, 2 Mo au plus. Il remplace la marque belprise sur les pages du client.</p>
          {#if logoError}<p class="form-error" role="alert">{logoError}</p>{/if}
          <div class="form-actions can-edit">
            {#if isDemo(current.session)}
              <span class="muted">Dans la démo, l’envoi de logo est désactivé.</span>
            {:else}
              <label class={['btn btn--small file-button', { 'file-button--busy': logoBusy }]}>
                {client.logoUrl ? 'Remplacer' : 'Choisir un fichier'}
                <input
                  class="visually-hidden"
                  type="file"
                  accept=".svg,.png,.webp,image/svg+xml,image/png,image/webp"
                  disabled={logoBusy}
                  onchange={uploadLogo}
                />
              </label>
            {/if}
            {#if client.logoUrl}
              <button class="btn btn--small" type="button" disabled={logoBusy} onclick={removeLogo}>Retirer</button>
            {/if}
          </div>
        </div>
      </div>
    </section>
    {@render settings()}
  </Drawer>

  <ConfirmDialog
    bind:open={confirmDelete}
    title="Supprimer {client.name} ?"
    confirmLabel="Supprimer définitivement"
    danger
    requireText={client.name}
    onConfirm={remove}
  >
    <p>
      {projects.length} projet(s), toutes leurs vidéos, leurs fichiers et leurs révisions seront supprimés.
      Les liens envoyés au client cesseront de fonctionner. Cette action est irréversible.
    </p>
  </ConfirmDialog>
{/if}

<style>

  .colors {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 12px;
  }

  .preview {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 6px;
    padding: 20px;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
  }

  .preview__eyebrow {
    font-family: var(--font-mono);
    font-size: 11.5px;
    opacity: 0.7;
  }

  .preview__title {
    font-family: var(--font-display);
    font-size: 28px;
    line-height: 1.1;
  }

  .preview__button {
    margin-top: 8px;
    padding: 8px 16px;
    border-radius: var(--radius-pill);
    color: #0a0a0b;
    font-size: 12.5px;
    font-weight: 600;
  }

  .contrast {
    font-size: 13px;
    color: var(--text-muted);
  }

  .contrast--low {
    padding: 10px 14px;
    border-radius: var(--radius-md);
    background: rgb(255 214 10 / 0.12);
    color: color-mix(in srgb, var(--status-changes) var(--status-ink, 100%), var(--text));
  }



  .file-button {
    cursor: pointer;
  }

  .file-button:focus-within {
    box-shadow: var(--focus-ring);
  }

  .file-button--busy {
    opacity: 0.55;
  }



  .narrow {
    max-width: 640px;
  }

  .client-head {
    display: flex;
    align-items: flex-start;
    gap: 20px;
  }

  .client-head__main {
    flex: 1;
    min-width: 0;
  }

  .projects {
    display: flex;
    flex-direction: column;
    gap: 28px;
  }

  .projects__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
  }

  .project {
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  .project__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 10px;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--border);
    font-size: 13px;
    color: var(--text-muted);
  }

  .project__name {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
  }

  .project__name a {
    color: var(--text);
    text-decoration: none;
  }

  .project__name a:hover {
    text-decoration: underline;
  }

  .drawer-subtitle {
    margin: 0 0 10px;
    font-size: 13px;
    font-weight: 600;
  }

  .logo-row {
    display: flex;
    align-items: flex-start;
    gap: 16px;
  }

  .logo-row__body {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
  }

  @media (max-width: 640px) {
    .client-head {
      flex-direction: column;
      gap: 12px;
    }
  }
</style>
