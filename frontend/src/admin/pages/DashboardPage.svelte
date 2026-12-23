<script lang="ts">
  import { api, ApiError } from '../../lib/api';
  import { formatBytes, formatRelative } from '../../lib/format';
  import { followLink } from '../../lib/router.svelte';
  import PageHead from '../components/PageHead.svelte';
  import { unread } from '../badge.svelte';
  import { current } from '../current.svelte';
  import type { StorageUsage } from '../session';

  interface RecentVideo {
    id: number;
    number: number;
    title: string;
    context: string;
    summary: string;
    at: string;
    versionId: number | null;
  }

  interface RecentItem {
    id: number;
    name: string;
    context: string | null;
    summary: string;
    at: string;
  }

  interface Dashboard {
    clients: number;
    projects: number;
    videos: number;
    todo: number;
    unread: number;
    transfers: number;
    storage: StorageUsage;
    recent: { videos: RecentVideo[]; transfers: RecentItem[] };
  }

  let data = $state<Dashboard | null>(null);
  let error = $state('');

  $effect(() => {
    api<Dashboard>('GET', '/api/admin/dashboard')
      .then((d) => {
        data = d;
        unread.count = d.unread;
      })
      .catch((e) => (error = e instanceof ApiError ? e.message : 'Chargement impossible.'));
  });

  /** One feed, newest first (audit UX-004): videos with their client and project, and transfers. */
  type FeedEntry = { key: string; href: string; number: number | null; name: string; context: string | null; summary: string; at: string };
  const feed = $derived<FeedEntry[]>(
    data === null
      ? []
      : [
          ...data.recent.videos.map((v) => ({
            key: `v${v.id}`,
            href: `/admin/videos/${v.id}${v.versionId ? `?version=${v.versionId}` : ''}`,
            number: v.number,
            name: v.title,
            context: v.context,
            summary: v.summary,
            at: v.at,
          })),
          ...data.recent.transfers.map((t) => ({
            key: `t${t.id}`,
            href: `/admin/transfers/${t.id}`,
            number: null,
            name: t.name,
            context: t.context === null ? 'Transfert' : `Transfert · ${t.context}`,
            summary: t.summary,
            at: t.at,
          })),
        ].sort((a, b) => b.at.localeCompare(a.at)),
  );

  const storageShare = $derived(data ? Math.round(Math.min(1, data.storage.ratio) * 100) : 0);
</script>

<PageHead eyebrow={current.session?.organization?.name ?? 'Organisation'} title="Tableau de bord" />

{#if error}<p class="form-error" role="alert">{error}</p>{/if}

<div class="tiles">
  <a class="tile" href="/admin/clients" onclick={followLink}>
    <span class="tile__label">Clients</span><span class="tile__value">{data?.clients ?? '–'}</span>
  </a>
  <a class="tile" href="/admin/projects" onclick={followLink}>
    <span class="tile__label">Projets</span><span class="tile__value">{data?.projects ?? '–'}</span>
  </a>
  <a class="tile" href="/admin/videos" onclick={followLink}>
    <span class="tile__label">Vidéos</span><span class="tile__value">{data?.videos ?? '–'}</span>
  </a>
  <a class="tile" href="/admin/revisions" onclick={followLink}>
    <span class="tile__label">Révisions à faire</span><span class="tile__value">{data?.todo ?? '–'}</span>
    {#if data && data.unread > 0}<span class="tile__sub tile__sub--accent">{data.unread} non lue{data.unread > 1 ? 's' : ''}</span>{/if}
  </a>
  <a class="tile" href="/admin/transfers" onclick={followLink}>
    <span class="tile__label">Transferts actifs</span><span class="tile__value">{data?.transfers ?? '–'}</span>
  </a>
  <a class="tile" href="/admin/settings" onclick={followLink}>
    <span class="tile__label">Stockage</span>
    {#if data && data.storage.quota === null}
      <!-- No quota: the volume used, never a percentage (audit BUG-003). -->
      <span class="tile__value tile__value--text">{formatBytes(data.storage.used + data.storage.reserved)}</span>
      <span class="tile__sub">sans limite</span>
    {:else}
      <span class="tile__value">{data ? (storageShare === 0 && data.storage.used + data.storage.reserved > 0 ? '< 1 %' : `${storageShare} %`) : '–'}</span>
      {#if data}<span class="tile__sub">{formatBytes(data.storage.used + data.storage.reserved)} sur {data.storage.quotaLabel}</span>{/if}
    {/if}
  </a>
</div>

<h2 class="section-title">Dernière activité</h2>
{#if data && feed.length === 0}
  <div class="empty">
    <p class="empty__title">Rien de neuf pour l’instant</p>
    <p class="empty__text">Les nouvelles versions, révisions et validations apparaîtront ici.</p>
  </div>
{:else}
  <section class="panel recent" aria-labelledby="recent-title">
    <h3 class="visually-hidden" id="recent-title">Vidéos et transferts</h3>
    <ul class="feed">
      {#each feed as entry (entry.key)}
        <li>
          <a class="feed__item" href={entry.href} onclick={followLink}>
            <span class="feed__head">
              {#if entry.number !== null}<span class="mono feed__num">{entry.number}</span>{/if}
              <span class="feed__name">{entry.name}</span>
              <span class="feed__when">{formatRelative(entry.at)}</span>
            </span>
            {#if entry.context}<span class="feed__context">{entry.context}</span>{/if}
            <span class="feed__summary">{entry.summary}</span>
          </a>
        </li>
      {/each}
    </ul>
  </section>
{/if}

<style>
  .tiles {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 12px;
  }

  .tile {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 18px 20px;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: var(--surface-1);
    color: inherit;
    text-decoration: none;
    transition: border-color 150ms ease;
  }

  .tile:hover {
    border-color: var(--border-strong);
  }

  .tile__label {
    font-size: 12.5px;
    color: var(--text-muted);
  }

  .tile__value {
    font-family: var(--font-display);
    font-size: 40px;
    line-height: 1;
  }

  .tile__value--text {
    font-size: 30px;
    white-space: nowrap;
  }

  .tile__sub {
    font-size: 12px;
    color: var(--text-muted);
  }

  .tile__sub--accent {
    color: var(--accent-text);
  }

  .section-title {
    margin: 32px 0 14px;
    font-family: var(--font-display);
    font-size: 26px;
    font-weight: 400;
  }

  .recent {
    max-width: 860px;
  }

  .feed {
    display: flex;
    flex-direction: column;
    margin: 8px -10px 0;
    padding: 0;
    list-style: none;
  }

  .feed__item {
    display: flex;
    flex-direction: column;
    gap: 3px;
    padding: 10px;
    border-radius: var(--radius-sm);
    color: inherit;
    text-decoration: none;
  }

  .feed__item:hover {
    background: var(--surface-3);
  }

  .feed__head {
    display: flex;
    align-items: baseline;
    gap: 8px;
  }

  .feed__num {
    color: var(--text-muted);
    font-size: 12px;
  }

  .feed__name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    font-weight: 500;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .feed__when {
    flex: none;
    color: var(--text-muted);
    font-size: 12px;
  }

  .feed__context {
    color: var(--text-muted);
    font-size: 12px;
  }

  .feed__summary {
    font-size: 13px;
  }
</style>
