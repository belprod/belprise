<script lang="ts">
  import { api, ApiError } from '../../lib/api';
  import { formatDate, normalize } from '../../lib/format';
  import { followLink } from '../../lib/router.svelte';
  import BulkBar from '../components/BulkBar.svelte';
  import Combobox from '../components/Combobox.svelte';
  import Icon from '../components/Icon.svelte';
  import PageHead from '../components/PageHead.svelte';
  import { readOnly } from '../current.svelte';
  import { patchEach } from '../lists/bulk';
  import { Selection } from '../lists/selection.svelte';
  import type { Client, Project } from '../types';

  let projects = $state<Project[] | null>(null);
  let clients = $state<Client[]>([]);
  let error = $state('');
  let query = $state('');
  let clientId = $state('');
  let showArchived = $state(false);
  let reload = $state(0);
  let busy = $state(false);
  const selection = new Selection();

  const visible = $derived(
    (projects ?? []).filter((p) => normalize(`${p.name} ${p.clientName}`).includes(normalize(query.trim()))),
  );

  $effect(() => {
    api<Client[]>('GET', '/api/admin/clients?archived=1').then((list) => (clients = list)).catch(() => {});
  });

  $effect(() => {
    const params = new URLSearchParams();
    if (clientId) params.set('client', clientId);
    if (showArchived) params.set('archived', '1');
    void reload;
    api<Project[]>('GET', `/api/admin/projects?${params}`)
      .then((list) => (projects = list))
      .catch((e) => (error = e instanceof ApiError ? e.message : 'Chargement impossible.'));
  });

  const chosen = $derived(visible.filter((p) => selection.has(p.id)));
  const allChecked = $derived(visible.length > 0 && chosen.length === visible.length);
  $effect(() => selection.keep(visible.map((p) => p.id)));

  async function setArchived(archived: boolean): Promise<void> {
    busy = true;
    error = await patchEach('/api/admin/projects', chosen.filter((p) => p.archived !== archived), { archived }, (p) => p.name);
    busy = false;
    selection.clear();
    reload++;
  }
</script>

<PageHead eyebrow="Projets" title="Projets">
  {#snippet actions()}
    <a class="can-edit btn btn--primary" href="/admin/projects/new{clientId ? `?client=${clientId}` : ''}" onclick={followLink}>
      <Icon name="plus" />Nouveau projet
    </a>
  {/snippet}
</PageHead>

<div class="toolbar">
  <div class="search">
    <label class="visually-hidden" for="projects-search">Rechercher un projet</label>
    <input id="projects-search" type="search" placeholder="Rechercher un projet ou un client…" bind:value={query} />
  </div>
  <label class="visually-hidden" for="projects-client">Client</label>
  <Combobox
    id="projects-client"
    bind:value={clientId}
    options={[{ value: '', label: 'Client : tous' }, ...clients.map((c) => ({ value: String(c.id), label: c.name }))]}
  />
  <label class="check"><input type="checkbox" bind:checked={showArchived} /> Archivés</label>
</div>

{#if !readOnly()}
  <BulkBar count={chosen.length} noun={['projet sélectionné', 'projets sélectionnés']} onClear={() => selection.clear()}>
    <button class="btn btn--small" type="button" disabled={busy} onclick={() => setArchived(true)}><Icon name="archive" />Archiver</button>
    <button class="btn btn--small" type="button" disabled={busy} onclick={() => setArchived(false)}>Désarchiver</button>
  </BulkBar>
{/if}

{#if error}
  <p class="form-error" role="alert">{error}</p>
{/if}
{#if projects === null}
  {#if !error}<p class="loading">Chargement…</p>{/if}
{:else if projects.length === 0}
  <div class="empty">
    <p class="empty__title">Aucun projet</p>
    <p class="empty__text">Un projet regroupe les vidéos d’un client.</p>
  </div>
{:else}
  <div class="table-wrap">
    <table class={['table', { 'has-selection': selection.size > 0 }]}>
      <thead>
        <tr>
          {#if !readOnly()}
            <th class="table__check">
              <label class="select-box select-box--head">
                <input type="checkbox" checked={allChecked} onchange={(e) => selection.setAll(visible.map((p) => p.id), e.currentTarget.checked)} />
                <span class="visually-hidden">Tout sélectionner</span>
              </label>
            </th>
          {/if}
          <th>Projet</th><th>Client</th><th>Vidéos</th><th>Créé le</th>
        </tr>
      </thead>
      <tbody>
        {#each visible as project (project.id)}
          <tr class={['selectable', { 'is-selected': selection.has(project.id) }]}>
            {#if !readOnly()}
              <td class="table__check">
                <label class="select-box">
                  <input type="checkbox" checked={selection.has(project.id)} onchange={() => selection.toggle(project.id)} />
                  <span class="visually-hidden">Sélectionner {project.name}</span>
                </label>
              </td>
            {/if}
            <td>
              <a class="table__main" href="/admin/projects/{project.id}" onclick={followLink}>{project.name}</a>
              {#if project.archived || project.clientArchived}<span class="pill pill--off">Archivé</span>{/if}
            </td>
            <td><a class="table__main" href="/admin/clients/{project.clientId}" onclick={followLink}>{project.clientName}</a></td>
            <td class="table__num">{project.videoCount}</td>
            <td class="muted">{formatDate(project.createdAt)}</td>
          </tr>
        {:else}
          <tr><td colspan="5" class="muted">Aucun projet ne correspond à « {query} ».</td></tr>
        {/each}
      </tbody>
    </table>
  </div>
{/if}

<style>
  /* Téléphone : sans la date de création. */
  @media (max-width: 600px) {
    .table th:last-child,
    .table td:last-child:not([colspan]) {
      display: none;
    }
  }
</style>
