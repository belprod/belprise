<script lang="ts">
  import { api, ApiError } from '../../lib/api';
  import { followLink } from '../../lib/router.svelte';
  import Combobox from '../components/Combobox.svelte';
  import DropImport from '../components/DropImport.svelte';
  import DateFilter from '../components/DateFilter.svelte';
  import Icon from '../components/Icon.svelte';
  import PageHead from '../components/PageHead.svelte';
  import VideoCollection from '../components/VideoCollection.svelte';
  import ViewToggle from '../components/ViewToggle.svelte';
  import { readViewMode } from '../lists/viewMode';
  import { VERSION_STATUS } from '../status';
  import type { Client, Project, Video } from '../types';

  let videos = $state<Video[] | null>(null);
  let clients = $state<Client[]>([]);
  let projects = $state<Project[]>([]);
  let tags = $state<string[]>([]);
  let error = $state('');
  let query = $state('');
  let clientId = $state('');
  let projectId = $state('');
  let tag = $state('');
  let status = $state('');
  let from = $state('');
  let to = $state('');
  let showArchived = $state(false);
  let mode = $state(readViewMode('videos'));

  // Phone (audit UX-002): the filters fold behind one button, with the number in use.
  let filtersOpen = $state(false);
  const activeFilters = $derived([clientId, projectId, tag, status, from || to, showArchived].filter(Boolean).length);

  const clientProjects = $derived(clientId ? projects.filter((p) => String(p.clientId) === clientId) : projects);
  const visible = $derived(videos ?? []);

  $effect(() => {
    api<Client[]>('GET', '/api/admin/clients?archived=1').then((list) => (clients = list)).catch(() => {});
    api<Project[]>('GET', '/api/admin/projects?archived=1').then((list) => (projects = list)).catch(() => {});
    api<string[]>('GET', '/api/admin/tags').then((list) => (tags = list)).catch(() => {});
  });

  let latest = 0;
  let refresh = $state(0);

  // Search (§5.7): free text (title, n°, client, project, tag) and filters, done by the server.
  $effect(() => {
    const params = new URLSearchParams();
    if (query.trim()) params.set('q', query.trim());
    if (clientId) params.set('client', clientId);
    if (projectId) params.set('project', projectId);
    if (tag) params.set('tag', tag);
    if (status) params.set('status', status);
    if (from) params.set('from', from);
    if (to) params.set('to', to);
    if (showArchived) params.set('archived', '1');
    void refresh; // a master dropped below created a video
    const ticket = ++latest;
    const timer = setTimeout(() => {
      api<Video[]>('GET', `/api/admin/videos?${params}`)
        // Filters changed quickly: only the answer to the latest request counts.
        .then((list) => {
          if (ticket === latest) videos = list;
        })
        .catch((e) => (error = e instanceof ApiError ? e.message : 'Chargement impossible.'));
    }, query ? 250 : 0);
    return () => clearTimeout(timer);
  });
</script>

<PageHead eyebrow="Vidéos" title="Vidéos">
  {#snippet actions()}
    <a class="btn btn--primary can-edit" href="/admin/videos/new" onclick={followLink}><Icon name="plus" />Nouvelle vidéo</a>
  {/snippet}
</PageHead>

<DropImport onCreated={() => refresh++} />

<div class="toolbar">
  <div class="search">
    <label class="visually-hidden" for="videos-search">Rechercher une vidéo</label>
    <input id="videos-search" type="search" placeholder="Titre, n°, client, projet, tag…" bind:value={query} />
  </div>
  <button
    class="btn filters-toggle"
    type="button"
    aria-expanded={filtersOpen}
    aria-controls="videos-filters"
    onclick={() => (filtersOpen = !filtersOpen)}
  >
    Filtres{activeFilters > 0 ? ` (${activeFilters})` : ''}
  </button>
  <div class={['filters', { 'filters--open': filtersOpen }]} id="videos-filters">
  <label class="visually-hidden" for="videos-client">Client</label>
  <Combobox
    id="videos-client"
    bind:value={clientId}
    onchange={() => (projectId = '')}
    options={[{ value: '', label: 'Client : tous' }, ...clients.map((c) => ({ value: String(c.id), label: c.name }))]}
  />
  <label class="visually-hidden" for="videos-project">Projet</label>
  <Combobox
    id="videos-project"
    bind:value={projectId}
    options={[{ value: '', label: 'Projet : tous' }, ...clientProjects.map((p) => ({ value: String(p.id), label: p.name, group: p.clientName }))]}
  />
  <label class="visually-hidden" for="videos-tag">Tag</label>
  <Combobox id="videos-tag" bind:value={tag} options={[{ value: '', label: 'Tag : tous' }, ...tags.map((name) => ({ value: name, label: name }))]} />
  <label class="visually-hidden" for="videos-status">Statut</label>
  <select class="select" id="videos-status" bind:value={status}>
    <option value="">Statut : tous</option>
    {#each Object.entries(VERSION_STATUS) as [value, label] (value)}
      {#if value !== 'in_progress'}<option {value}>{label}</option>{/if}
    {/each}
    <option value="unpublished">Non publiée</option>
  </select>
  <DateFilter id="videos-date" bind:from bind:to />
  <label class="check"><input type="checkbox" bind:checked={showArchived} /> Archivées</label>
  </div>
  <ViewToggle bind:mode list="videos" />
</div>

{#if error}
  <p class="form-error" role="alert">{error}</p>
{:else if videos === null}
  <p class="loading">Chargement…</p>
{:else if videos.length === 0 && !query && !clientId && !tag && !status && !from && !to && !projectId && !showArchived}
  <div class="empty">
    <p class="empty__title">Aucune vidéo</p>
    <p class="empty__text">Chaque vidéo reçoit un numéro unique, à partir de 1001.</p>
  </div>
{:else}
  <VideoCollection videos={visible} {mode} onChanged={() => refresh++} />
{/if}

<style>
  /* Computer: the filters sit in the toolbar. */
  .filters {
    display: contents;
  }

  .filters-toggle {
    display: none;
  }

  /* Phone and narrow tablet: one button, the first video stays in view (audit UX-002). */
  @media (max-width: 900px) {
    .filters-toggle {
      display: inline-flex;
    }

    .filters {
      display: none;
      flex: 1 1 100%;
      flex-wrap: wrap;
      align-items: center;
      gap: 10px;
    }

    .filters--open {
      display: flex;
    }
  }
</style>
