<script lang="ts">
  import { api, ApiError } from '../../lib/api';
  import { formatDate, normalize, plural } from '../../lib/format';
  import { followLink } from '../../lib/router.svelte';
  import BulkBar from '../components/BulkBar.svelte';
  import ClientLogo from '../components/ClientLogo.svelte';
  import Icon from '../components/Icon.svelte';
  import PageHead from '../components/PageHead.svelte';
  import ViewToggle from '../components/ViewToggle.svelte';
  import { readOnly } from '../current.svelte';
  import { patchEach } from '../lists/bulk';
  import { Selection } from '../lists/selection.svelte';
  import { readViewMode } from '../lists/viewMode';
  import type { Client } from '../types';

  let clients = $state<Client[] | null>(null);
  let error = $state('');
  let query = $state('');
  let showArchived = $state(false);
  let mode = $state(readViewMode('clients'));
  let reload = $state(0);
  let busy = $state(false);
  const selection = new Selection();

  const visible = $derived((clients ?? []).filter((client) => normalize(client.name).includes(normalize(query.trim()))));
  const chosen = $derived(visible.filter((c) => selection.has(c.id)));
  const allChecked = $derived(visible.length > 0 && chosen.length === visible.length);

  $effect(() => {
    const archived = showArchived;
    void reload;
    api<Client[]>('GET', `/api/admin/clients${archived ? '?archived=1' : ''}`)
      .then((list) => (clients = list))
      .catch((e) => (error = e instanceof ApiError ? e.message : 'Chargement impossible.'));
  });
  $effect(() => selection.keep(visible.map((c) => c.id)));

  async function setArchived(archived: boolean): Promise<void> {
    busy = true;
    error = await patchEach('/api/admin/clients', chosen.filter((c) => c.archived !== archived), { archived }, (c) => c.name);
    busy = false;
    selection.clear();
    reload++;
  }

  const LINK_STATUS = { active: 'Actif', disabled: 'Désactivé', expired: 'Expiré' } as const;
  const linkLabel = (client: Client): string =>
    client.link ? `${LINK_STATUS[client.link.status]}${client.link.hasPassword ? ' · mot de passe' : ''}` : '';
</script>

<PageHead eyebrow={clients ? plural(visible.length, 'client') : 'Clients'} title="Clients">
  {#snippet actions()}
    <a class="btn btn--primary can-edit" href="/admin/clients/new" onclick={followLink}><Icon name="plus" />Nouveau client</a>
  {/snippet}
</PageHead>

<div class="toolbar">
  <div class="search">
    <label class="visually-hidden" for="clients-search">Rechercher un client</label>
    <input id="clients-search" type="search" placeholder="Rechercher un client…" bind:value={query} />
  </div>
  <label class="check"><input type="checkbox" bind:checked={showArchived} /> Archivés</label>
  <ViewToggle bind:mode list="clients" />
</div>

{#if !readOnly()}
  <BulkBar count={chosen.length} noun={['client sélectionné', 'clients sélectionnés']} onClear={() => selection.clear()}>
    <button class="btn btn--small" type="button" disabled={busy} onclick={() => setArchived(true)}><Icon name="archive" />Archiver</button>
    <button class="btn btn--small" type="button" disabled={busy} onclick={() => setArchived(false)}>Désarchiver</button>
  </BulkBar>
{/if}

{#if error}
  <p class="form-error" role="alert">{error}</p>
{/if}
{#if clients === null}
  {#if !error}<p class="loading">Chargement…</p>{/if}
{:else if clients.length === 0}
  <div class="empty">
    <p class="empty__title">Aucun client</p>
    <p class="empty__text">Créez votre premier client pour lui envoyer des vidéos.</p>
  </div>
{:else if visible.length === 0}
  <p class="muted">Aucun client ne correspond à « {query} ».</p>
{:else if mode === 'grid'}
  <ul class={['client-grid', { 'has-selection': selection.size > 0 }]}>
    {#each visible as client (client.id)}
      <li class={['client-card', 'selectable', { 'client-card--selected': selection.has(client.id) }]}>
        <a class="client-card__link" href="/admin/clients/{client.id}" onclick={followLink}>
          <ClientLogo url={client.logoUrl} name={client.name} size="card" />
          <span class="client-card__body">
            <span class="client-card__name">{client.name}{#if client.archived} <span class="pill pill--off">Archivé</span>{/if}</span>
            <span class="client-card__meta">
              <span><Icon name="folder" size={14} />{client.projectCount ?? 0}</span>
              <span><Icon name="film" size={14} />{client.videoCount ?? 0}</span>
              {#if client.link}<span class="client-card__link-state"><span class={['dot', { 'dot--on': client.link.status === 'active' }]}></span>{linkLabel(client)}</span>{/if}
            </span>
          </span>
        </a>
        {#if !readOnly()}
          <label class="client-card__check select-box">
            <input type="checkbox" checked={selection.has(client.id)} onchange={() => selection.toggle(client.id)} />
            <span class="visually-hidden">Sélectionner {client.name}</span>
          </label>
        {/if}
      </li>
    {/each}
  </ul>
{:else}
  <div class="table-wrap">
    <table class={['table', { 'has-selection': selection.size > 0 }]}>
      <thead>
        <tr>
          {#if !readOnly()}
            <th class="table__check">
              <label class="select-box select-box--head">
                <input type="checkbox" checked={allChecked} onchange={(e) => selection.setAll(visible.map((c) => c.id), e.currentTarget.checked)} />
                <span class="visually-hidden">Tout sélectionner</span>
              </label>
            </th>
          {/if}
          <th>Client</th><th>Projets</th><th>Vidéos</th><th>Espace client</th><th>Créé le</th>
        </tr>
      </thead>
      <tbody>
        {#each visible as client (client.id)}
          <tr class={['selectable', { 'is-selected': selection.has(client.id) }]}>
            {#if !readOnly()}
              <td class="table__check">
                <label class="select-box">
                  <input type="checkbox" checked={selection.has(client.id)} onchange={() => selection.toggle(client.id)} />
                  <span class="visually-hidden">Sélectionner {client.name}</span>
                </label>
              </td>
            {/if}
            <td>
              <span class="client-cell">
                <ClientLogo url={client.logoUrl} name={client.name} size="sm" />
                <a class="table__main" href="/admin/clients/{client.id}" onclick={followLink}>{client.name}</a>
                {#if client.archived}<span class="pill pill--off">Archivé</span>{/if}
              </span>
            </td>
            <td class="table__num">{client.projectCount}</td>
            <td class="table__num">{client.videoCount}</td>
            <td>{linkLabel(client)}</td>
            <td class="muted">{formatDate(client.createdAt)}</td>
          </tr>
        {/each}
      </tbody>
    </table>
  </div>
{/if}

<style>
  .client-cell {
    display: flex;
    align-items: center;
    gap: 14px;
  }

  .client-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
    gap: 18px;
    margin: 0;
    padding: 0;
    list-style: none;
  }

  .client-card {
    position: relative;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    background: var(--surface-2);
  }

  .client-card:hover {
    border-color: var(--border-strong);
  }

  .client-card--selected {
    border-color: var(--accent);
  }

  .client-card__link {
    display: flex;
    flex-direction: column;
    color: inherit;
    text-decoration: none;
  }

  .client-card__body {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 14px 16px 16px;
  }

  .client-card__name {
    font-weight: 500;
    font-size: 15.5px;
  }

  .client-card__meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px 14px;
    font-size: 13px;
    color: var(--text-muted);
  }

  .client-card__meta > span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
  }

  .client-card__link-state {
    margin-left: auto;
  }

  .client-card__check {
    position: absolute;
    top: 10px;
    left: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: var(--radius-sm);
    background: rgb(10 10 11 / 0.72);
  }

  /* Téléphone : le client et ses vidéos ; le reste est sur sa fiche. */
  @media (max-width: 600px) {
    .table th:nth-last-child(4),
    .table td:nth-last-child(4),
    .table th:nth-last-child(2),
    .table td:nth-last-child(2),
    .table th:nth-last-child(1),
    .table td:nth-last-child(1) {
      display: none;
    }
  }
</style>
