<script lang="ts">
  import { canDelete, readOnly } from '../current.svelte';
  import { api, ApiError } from '../../lib/api';
  import { formatBytes, formatLongDate } from '../../lib/format';
  import { followLink, navigate, queryId } from '../../lib/router.svelte';
  import ActionsMenu from '../components/ActionsMenu.svelte';
  import ConfirmDialog from '../components/ConfirmDialog.svelte';
  import Drawer from '../components/Drawer.svelte';
  import Icon from '../components/Icon.svelte';
  import LinkPanel from '../components/LinkPanel.svelte';
  import Combobox from '../components/Combobox.svelte';
  import PageHead from '../components/PageHead.svelte';
  import TagInput from '../components/TagInput.svelte';
  import ReviewPlayer from '../versions/ReviewPlayer.svelte';
  import VersionsPanel from '../versions/VersionsPanel.svelte';
  import type { Project, Video } from '../types';

  /** null: creation page */
  let { id }: { id: number | null } = $props();

  let video = $state<Video | null>(null);
  let projects = $state<Project[]>([]);
  let suggestions = $state<string[]>([]);
  let loadError = $state('');

  let title = $state('');
  let projectId = $state(queryId('project') === null ? '' : String(queryId('project')));
  let tags = $state<string[]>([]);
  let downloadAllowed = $state(true);
  let saving = $state(false);
  let saved = $state(false);
  let formError = $state('');
  let invalidField = $state('');
  let confirmDelete = $state(false);
  let confirmArchive = $state(false);
  let editing = $state(false);
  // Bumped after archiving: the versions and the review reload.
  let versionsKey = $state(0);
  let archivePlan = $state<{ possible: boolean; keep: { number: number; status: string } | null; delete: number[]; revisions: number; freedBytes: number } | null>(null);

  // Projects grouped by client for the project list.
  const groups = $derived.by(() => {
    const map = new Map<string, Project[]>();
    for (const project of projects) {
      map.set(project.clientName, [...(map.get(project.clientName) ?? []), project]);
    }
    return [...map.entries()].sort(([a], [b]) => a.localeCompare(b, 'fr'));
  });

  $effect(() => {
    api<string[]>('GET', '/api/admin/tags').then((list) => (suggestions = list)).catch(() => {});
    if (id === null) {
      api<Project[]>('GET', '/api/admin/projects').then((list) => (projects = list)).catch(() => (loadError = 'Chargement impossible.'));
      return;
    }
    api<Video>('GET', `/api/admin/videos/${id}`)
      .then(fill)
      .catch((e) => (loadError = e instanceof ApiError && e.status === 404 ? 'Cette vidéo n’existe pas.' : 'Chargement impossible.'));
  });

  function fill(loaded: Video): void {
    video = loaded;
    title = loaded.title;
    tags = loaded.tags;
    downloadAllowed = loaded.downloadAllowed;
  }

  async function save(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    saving = true;
    saved = false;
    formError = '';
    invalidField = '';
    try {
      if (video === null) {
        const created = await api<Video>('POST', '/api/admin/videos', {
          projectId: Number(projectId) || 0,
          title,
          tags,
          downloadAllowed,
        });
        navigate(`/admin/videos/${created.id}`, { replace: true });
      } else {
        fill(await api<Video>('PATCH', `/api/admin/videos/${video.id}`, { title, tags }));
        saved = true;
        editing = false;
      }
    } catch (e) {
      formError = e instanceof ApiError ? e.message : 'Une erreur est survenue.';
      invalidField = e instanceof ApiError && typeof e.data.field === 'string' ? e.data.field : '';
    } finally {
      saving = false;
    }
  }

  let closing = $state(false);
  async function setReviewsClosed(reviewsClosed: boolean): Promise<void> {
    if (video === null) return;
    closing = true;
    try {
      fill(await api<Video>('PATCH', `/api/admin/videos/${video.id}`, { reviewsClosed }));
    } finally {
      closing = false;
    }
  }

  let keeping = $state(false);
  /** « Conserver » (§5.13): the automatic archiving is pushed back 6 months. */
  async function keep(): Promise<void> {
    if (video === null) return;
    keeping = true;
    try {
      fill(await api<Video>('POST', `/api/admin/videos/${video.id}/keep`));
    } finally {
      keeping = false;
    }
  }

  let downloadBusy = $state(false);
  async function setDownload(allowed: boolean): Promise<void> {
    if (video === null) return;
    downloadBusy = true;
    try {
      fill(await api<Video>('PATCH', `/api/admin/videos/${video.id}`, { downloadAllowed: allowed }));
    } finally {
      downloadBusy = false;
    }
  }

  async function setArchived(archived: boolean): Promise<void> {
    if (video === null) return;
    fill(await api<Video>('PATCH', `/api/admin/videos/${video.id}`, { archived }));
  }

  /** Archiving deletes for good: what it keeps and deletes is shown first. */
  async function askArchive(): Promise<void> {
    if (video === null) return;
    archivePlan = await api('GET', `/api/admin/videos/${video.id}/archive`);
    confirmArchive = true;
  }

  async function archive(): Promise<void> {
    if (video === null) return;
    fill(await api<Video>('POST', `/api/admin/videos/${video.id}/archive`));
    versionsKey++;
  }

  async function remove(): Promise<void> {
    if (video === null) return;
    await api('DELETE', `/api/admin/videos/${video.id}`);
    navigate(`/admin/projects/${video.projectId}`, { replace: true });
  }
</script>

{#snippet fiche()}
  <form class="fiche" onsubmit={save} novalidate>
    <fieldset class="fieldset-contents" disabled={readOnly()}>
      <div class="form-grid">
        {#if video === null}
          <div class="field">
            <label class="field__label" for="video-project">Projet</label>
            <Combobox
              id="video-project"
              field
              required
              invalid={invalidField === 'projectId'}
              placeholder="Choisir un projet"
              bind:value={projectId}
              options={groups.flatMap(([clientName, list]) => list.map((p) => ({ value: String(p.id), label: p.name, group: clientName })))}
            />
            {#if projects.length === 0}
              <p class="field__hint">Aucun projet : <a href="/admin/projects/new" onclick={followLink}>créez-en un</a> d’abord.</p>
            {/if}
          </div>
        {/if}
        <div class="field">
          <label class="field__label" for="video-title">Titre</label>
          <input class="input" id="video-title" required maxlength="160" aria-invalid={invalidField === 'title'} bind:value={title} />
        </div>
        <div class="field">
          <label class="field__label" for="video-tags">Tags</label>
          <TagInput id="video-tags" bind:tags {suggestions} />
          <p class="field__hint">Entrée ou virgule pour ajouter un tag.</p>
        </div>
        {#if video === null}
          <label class="check"><input type="checkbox" bind:checked={downloadAllowed} /> Téléchargement du master autorisé</label>
        {/if}
      </div>
      {#if formError}<p class="form-error" role="alert">{formError}</p>{/if}
      <div class="form-actions can-edit">
        <button class="btn btn--primary" type="submit" disabled={saving}>{video ? 'Enregistrer' : 'Créer la vidéo'}</button>
      </div>
    </fieldset>
  </form>
{/snippet}

{#if loadError}
  <PageHead eyebrow="Vidéo" title="Introuvable" back={{ href: '/admin/videos', label: 'Vidéos' }} />
  <p class="form-error" role="alert">{loadError}</p>
{:else if id !== null && video === null}
  <p class="loading">Chargement…</p>
{:else if video === null}
  <PageHead eyebrow="Vidéos" title="Nouvelle vidéo" back={{ href: '/admin/videos', label: 'Vidéos' }} />
  <div class="panel narrow">{@render fiche()}</div>
{:else}
  <PageHead
    eyebrow={`N° ${video.number}${video.lastVersion ? ` · V${video.lastVersion}` : ''}${video.archived ? ' · archivée' : ''}`}
    title={video.title}
    crumbs={[
      { href: '/admin/clients', label: 'Clients' },
      { href: `/admin/clients/${video.clientId}`, label: video.clientName },
      { href: `/admin/projects/${video.projectId}`, label: video.projectName },
    ]}
  >
    {#snippet actions()}
      {#if !readOnly()}
        {#if !video!.archived}
          <button
            class={['btn', { 'btn--on': video!.reviewsClosed }]}
            type="button"
            aria-pressed={video!.reviewsClosed}
            disabled={closing}
            title={video!.reviewsClosed ? 'Le client peut de nouveau écrire des révisions et valider.' : 'Le client ne voit plus que la vidéo : ni outils de révision, ni anciennes révisions, ni validation.'}
            onclick={() => setReviewsClosed(!video!.reviewsClosed)}
          >
            <Icon name={video!.reviewsClosed ? 'lock' : 'unlock'} />
            {video!.reviewsClosed ? 'Rouvrir les révisions' : 'Clore les révisions'}
          </button>
        {/if}
        <button class="btn" type="button" onclick={() => (editing = true)}><Icon name="pencil" />Modifier</button>
        <ActionsMenu
          label="Plus d’actions sur la vidéo"
          items={[
            video!.archived
              ? { label: 'Désarchiver la vidéo', onSelect: () => setArchived(false) }
              : { label: 'Archiver la vidéo…', onSelect: askArchive },
            ...(canDelete() ? [{ label: 'Supprimer la vidéo…', danger: true, onSelect: () => (confirmDelete = true) }] : []),
          ]}
        />
      {/if}
    {/snippet}
    {#snippet below()}
      {#if video!.tags.length > 0}
        <ul class="tags" aria-label="Tags">
          {#each video!.tags as tag (tag)}<li class="tag">{tag}</li>{/each}
        </ul>
      {/if}
      {#if saved}<span class="visually-hidden" role="status">Enregistré</span>{/if}
    {/snippet}
  </PageHead>
  {#if video.autoArchiveAt}
    <div class="notice notice--action" role="status">
      <p>
        Archivage automatique prévu le {formatLongDate(video.autoArchiveAt)} : ni nouvelle version ni révision depuis 6 mois. Seule la dernière version validée sera
        gardée ; les autres versions et toutes les révisions seront supprimées.
      </p>
      {#if !readOnly()}
        <button type="button" class="btn btn--small" disabled={keeping} onclick={keep}>Conserver</button>
      {/if}
    </div>
  {/if}
  {#if video.reviewsClosed}
    <p class="notice">Révisions closes : le client ne voit plus que la vidéo (et le téléchargement s’il est autorisé). L’équipe garde tout ici.</p>
  {/if}

  {#key versionsKey}<ReviewPlayer {video} />{/key}

  {#if video.links}
    <section class="links" aria-labelledby="links-title">
      <div class="links__head">
        <h2 class="section-title" id="links-title">Liens</h2>
        <label class="check can-edit">
          <input type="checkbox" checked={video.downloadAllowed} disabled={downloadBusy || readOnly()} onchange={(e) => setDownload(e.currentTarget.checked)} />
          Téléchargement du master autorisé
        </label>
      </div>
      <LinkPanel
        bind:link={video.links.client}
        title="Lien Client"
        description="Versions, révisions, validation et téléchargement du master."
      />
      <LinkPanel
        bind:link={video.links.view}
        title="Lien Visualisation"
        description="La dernière version validée, ou à défaut la dernière publiée. Rien d’autre."
      />
    </section>
  {/if}

  {#key versionsKey}<VersionsPanel {video} />{/key}

  <Drawer bind:open={editing} title="Modifier la vidéo">
    {@render fiche()}
  </Drawer>

  <ConfirmDialog
    bind:open={confirmArchive}
    title="Archiver cette vidéo ?"
    confirmLabel={archivePlan?.possible ? 'Archiver définitivement' : 'Fermer'}
    danger={archivePlan?.possible ?? false}
    onConfirm={() => (archivePlan?.possible ? archive() : Promise.resolve())}
  >
    {#if archivePlan?.possible && archivePlan.keep}
      <p>
        La <strong>V{archivePlan.keep.number}</strong>{archivePlan.keep.status === 'approved' ? ' (validée)' : ''} reste dans la
        bibliothèque du client, à revoir et à télécharger.
      </p>
      <p>
        Supprimé définitivement :
        {archivePlan.delete.length > 0 ? archivePlan.delete.map((n) => `V${n}`).join(', ') : 'aucune autre version'},
        {archivePlan.revisions} révision{archivePlan.revisions > 1 ? 's' : ''}.
        {#if archivePlan.freedBytes > 0}<strong>{formatBytes(archivePlan.freedBytes)}</strong> libérés.{/if}
      </p>
      <p>Cette action est irréversible.</p>
    {:else}
      <p>Cette vidéo n’a aucune version publiée : il n’y a rien à garder dans la bibliothèque du client. Publiez d’abord une version.</p>
    {/if}
  </ConfirmDialog>

  <ConfirmDialog bind:open={confirmDelete} title="Supprimer cette vidéo ?" confirmLabel="Supprimer définitivement" danger onConfirm={remove}>
    <p>
      « {video.title} » (n° {video.number}), ses versions, leurs fichiers et ses révisions seront supprimés. Ses liens cesseront
      de fonctionner. Cette action est irréversible.
    </p>
  </ConfirmDialog>
{/if}

<style>

  .tags {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin: 4px 0 0;
    padding: 0;
    list-style: none;
  }

  .links {
    display: flex;
    flex-direction: column;
    gap: 10px;
  }

  .links__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 16px;
  }
</style>
