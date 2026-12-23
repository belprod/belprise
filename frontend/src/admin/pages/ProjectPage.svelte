<script lang="ts">
  import { canDelete, readOnly } from '../current.svelte';
  import { api, ApiError } from '../../lib/api';
  import { formatDate, plural } from '../../lib/format';
  import { followLink, navigate, queryId } from '../../lib/router.svelte';
  import ActionsMenu from '../components/ActionsMenu.svelte';
  import ConfirmDialog from '../components/ConfirmDialog.svelte';
  import Combobox from '../components/Combobox.svelte';
  import DropImport from '../components/DropImport.svelte';
  import Icon from '../components/Icon.svelte';
  import PageHead from '../components/PageHead.svelte';
  import VideoCollection from '../components/VideoCollection.svelte';
  import ViewToggle from '../components/ViewToggle.svelte';
  import { readViewMode } from '../lists/viewMode';
  import type { Client, Project, Video } from '../types';

  /** null: creation page */
  let { id }: { id: number | null } = $props();

  let project = $state<Project | null>(null);
  let videos = $state<Video[]>([]);
  let clients = $state<Client[]>([]);
  let loadError = $state('');

  let name = $state('');
  let clientId = $state(queryId('client') === null ? '' : String(queryId('client')));
  let saving = $state(false);
  let saved = $state(false);
  let formError = $state('');
  let confirmDelete = $state(false);
  let renaming = $state(false);
  let mode = $state(readViewMode('project'));
  const todo = $derived(videos.reduce((n, v) => n + (v.todoCount ?? 0), 0));

  function loadVideos(): void {
    if (project) api<Video[]>('GET', `/api/admin/videos?project=${project.id}&archived=1`).then((list) => (videos = list)).catch(() => {});
  }

  $effect(() => {
    if (id === null) {
      api<Client[]>('GET', '/api/admin/clients').then((list) => (clients = list)).catch(() => (loadError = 'Chargement impossible.'));
      return;
    }
    const projectId = id;
    Promise.all([
      api<Project>('GET', `/api/admin/projects/${projectId}`),
      api<Video[]>('GET', `/api/admin/videos?project=${projectId}&archived=1`),
    ])
      .then(([loaded, list]) => {
        project = loaded;
        name = loaded.name;
        videos = list;
      })
      .catch((e) => (loadError = e instanceof ApiError && e.status === 404 ? 'Ce projet n’existe pas.' : 'Chargement impossible.'));
  });

  async function save(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    saving = true;
    saved = false;
    formError = '';
    try {
      if (project === null) {
        const created = await api<Project>('POST', '/api/admin/projects', { clientId: Number(clientId) || 0, name });
        navigate(`/admin/projects/${created.id}`, { replace: true });
      } else {
        project = await api<Project>('PATCH', `/api/admin/projects/${project.id}`, { name });
        saved = true;
        renaming = false;
      }
    } catch (e) {
      formError = e instanceof ApiError ? e.message : 'Une erreur est survenue.';
    } finally {
      saving = false;
    }
  }

  async function setArchived(archived: boolean): Promise<void> {
    if (project === null) return;
    project = await api<Project>('PATCH', `/api/admin/projects/${project.id}`, { archived });
  }

  async function remove(): Promise<void> {
    if (project === null) return;
    await api('DELETE', `/api/admin/projects/${project.id}`);
    navigate(`/admin/clients/${project.clientId}`, { replace: true });
  }
</script>

{#if loadError}
  <PageHead eyebrow="Projet" title="Introuvable" back={{ href: '/admin/projects', label: 'Projets' }} />
  <p class="form-error" role="alert">{loadError}</p>
{:else if id !== null && project === null}
  <p class="loading">Chargement…</p>
{:else if project === null}
  <PageHead eyebrow="Projets" title="Nouveau projet" back={{ href: '/admin/projects', label: 'Projets' }} />

  <form class="panel narrow" onsubmit={save} novalidate>
    <fieldset class="fieldset-contents" disabled={readOnly()}>
    <div class="form-grid">
      <div class="field">
        <label class="field__label" for="project-client">Client</label>
        <Combobox
          id="project-client"
          field
          required
          placeholder="Choisir un client"
          bind:value={clientId}
          options={clients.map((c) => ({ value: String(c.id), label: c.name }))}
        />
        {#if clients.length === 0}
          <p class="field__hint">Aucun client : <a href="/admin/clients/new" onclick={followLink}>créez-en un</a> d’abord.</p>
        {/if}
      </div>
      <div class="field">
        <label class="field__label" for="project-name">Nom du projet</label>
        <input class="input" id="project-name" required maxlength="160" bind:value={name} />
      </div>
    </div>
    {#if formError}<p class="form-error" role="alert">{formError}</p>{/if}
    <div class="form-actions can-edit">
      <button class="btn btn--primary" type="submit" disabled={saving}>Créer le projet</button>
    </div>
    </fieldset>
  </form>
{:else}
  <PageHead
    eyebrow={`${plural(videos.length, 'vidéo')}${todo ? ` · ${plural(todo, 'révision')} à faire` : ''} · créé le ${formatDate(project.createdAt)}${project.archived ? ' · archivé' : ''}`}
    title={project.name}
    crumbs={[{ href: '/admin/clients', label: 'Clients' }, { href: `/admin/clients/${project.clientId}`, label: project.clientName }]}
  >
    {#snippet actions()}
      {#if !readOnly()}
        <button class="btn" type="button" onclick={() => (renaming = !renaming)}><Icon name="pencil" />Renommer</button>
        <a class="btn" href="/admin/videos/new?project={project!.id}" onclick={followLink}><Icon name="plus" />Nouvelle vidéo</a>
        <ActionsMenu
          label="Plus d’actions sur le projet"
          items={[
            { label: project!.archived ? 'Désarchiver le projet' : 'Archiver le projet', onSelect: () => setArchived(!project!.archived) },
            ...(canDelete() ? [{ label: 'Supprimer le projet…', danger: true, onSelect: () => (confirmDelete = true) }] : []),
          ]}
        />
      {/if}
    {/snippet}
    {#snippet below()}
      {#if renaming}
        <form class="rename" onsubmit={save} novalidate>
          <label class="visually-hidden" for="project-name">Nom du projet</label>
          <input class="input" id="project-name" required maxlength="160" bind:value={name} />
          <button class="btn btn--primary btn--small" type="submit" disabled={saving}>Enregistrer</button>
          <button class="btn btn--small" type="button" onclick={() => ((renaming = false), (name = project!.name))}>Annuler</button>
        </form>
        {#if formError}<p class="form-error" role="alert">{formError}</p>{/if}
      {/if}
      {#if saved}<span class="visually-hidden" role="status">Enregistré</span>{/if}
    {/snippet}
  </PageHead>

  <div class="bar">
    <div class="bar__drop"><DropImport projectId={project.id} onCreated={loadVideos} /></div>
    <ViewToggle bind:mode list="project" />
  </div>

  <VideoCollection {videos} {mode} context={false} empty="Aucune vidéo pour l’instant : glissez des masters ci-dessus." onChanged={loadVideos} />

  <ConfirmDialog bind:open={confirmDelete} title="Supprimer ce projet ?" confirmLabel="Supprimer définitivement" danger onConfirm={remove}>
    <p>
      « {project.name} » et ses {videos.length} vidéo(s) seront supprimés, avec leurs fichiers, leurs révisions et leurs liens.
      Cette action est irréversible.
    </p>
  </ConfirmDialog>
{/if}

<style>
  .narrow {
    max-width: 640px;
  }

  .rename {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    max-width: 640px;
    margin-top: 6px;
  }

  .rename .input {
    flex: 1 1 260px;
  }

  .bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
  }

  .bar__drop {
    flex: 1 1 420px;
    min-width: 0;
  }

  .bar__drop:empty {
    display: none;
  }
</style>
