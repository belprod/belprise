<script lang="ts">
  import { api } from '../../lib/api';
  import { formatBytes, formatDate, plural } from '../../lib/format';
  import { followLink } from '../../lib/router.svelte';
  import { readOnly } from '../current.svelte';
  import { patchEach, runBulk } from '../lists/bulk';
  import { Selection } from '../lists/selection.svelte';
  import type { ViewMode } from '../lists/viewMode';
  import { VERSION_STATUS } from '../status';
  import type { Video } from '../types';
  import BulkBar from './BulkBar.svelte';
  import ConfirmDialog from './ConfirmDialog.svelte';
  import Icon from './Icon.svelte';
  import VideoCard from './VideoCard.svelte';

  // Videos as a list or thumbnails, with grouped archiving (3.3). Used by the
  // video list, a project and a client.
  let {
    videos,
    mode,
    context = true,
    empty = 'Aucune vidéo ne correspond à ces critères.',
    onChanged,
  }: {
    videos: Video[];
    mode: ViewMode;
    /** Show the client and project of each video */
    context?: boolean;
    empty?: string;
    onChanged: () => void;
  } = $props();

  const selection = new Selection();
  let busy = $state(false);
  let error = $state('');
  let confirmArchive = $state(false);
  type Plan = { possible: boolean; delete: number[]; revisions: number; freedBytes: number };
  let plans = $state<{ video: Video; plan: Plan }[]>([]);

  const chosen = $derived(videos.filter((v) => selection.has(v.id)));
  const allChecked = $derived(videos.length > 0 && chosen.length === videos.length);
  $effect(() => selection.keep(videos.map((v) => v.id)));

  const possible = $derived(plans.filter((p) => p.plan.possible));
  const impossible = $derived(plans.filter((p) => !p.plan.possible));
  const deletedVersions = $derived(possible.reduce((n, p) => n + p.plan.delete.length, 0));
  const deletedRevisions = $derived(possible.reduce((n, p) => n + p.plan.revisions, 0));
  const freed = $derived(possible.reduce((n, p) => n + p.plan.freedBytes, 0));

  /** Archiving deletes for good (§5.13): what it would keep and delete is shown first. */
  async function askArchive(): Promise<void> {
    busy = true;
    error = '';
    try {
      const list = chosen.filter((v) => !v.archived);
      plans = await Promise.all(list.map(async (video) => ({ video, plan: await api<Plan>('GET', `/api/admin/videos/${video.id}/archive`) })));
      confirmArchive = plans.length > 0;
    } catch {
      error = 'Le récapitulatif n’a pas pu être préparé.';
    } finally {
      busy = false;
    }
  }

  async function archive(): Promise<void> {
    error = await runBulk(possible.map((p) => p.video), (v) => api('POST', `/api/admin/videos/${v.id}/archive`), (v) => v.title);
    selection.clear();
    onChanged();
  }

  async function unarchive(): Promise<void> {
    busy = true;
    error = await patchEach('/api/admin/videos', chosen.filter((v) => v.archived), { archived: false }, (v) => v.title);
    busy = false;
    selection.clear();
    onChanged();
  }
</script>

{#if !readOnly()}
  <BulkBar count={chosen.length} noun={['vidéo sélectionnée', 'vidéos sélectionnées']} onClear={() => selection.clear()}>
    <button class="btn btn--small" type="button" disabled={busy} onclick={askArchive}><Icon name="archive" />Archiver…</button>
    <button class="btn btn--small" type="button" disabled={busy} onclick={unarchive}>Désarchiver</button>
  </BulkBar>
{/if}
{#if error}<p class="form-error" role="alert">{error}</p>{/if}

{#if videos.length === 0}
  <p class="muted">{empty}</p>
{:else if mode === 'grid'}
  <ul class={['video-grid', { 'has-selection': selection.size > 0 }]}>
    {#each videos as video (video.id)}
      <li>
        <VideoCard
          {video}
          context={context ? `${video.clientName} · ${video.projectName}` : ''}
          selected={readOnly() ? null : selection.has(video.id)}
          onToggle={() => selection.toggle(video.id)}
        />
      </li>
    {/each}
  </ul>
{:else}
  <div class="table-wrap">
    <table class={['table', 'table--stack', 'videos-table', { 'has-selection': selection.size > 0, 'videos-table--context': context }]}>
      <thead>
        <tr>
          {#if !readOnly()}
            <th class="table__check">
              <label class="select-box select-box--head">
                <input type="checkbox" checked={allChecked} onchange={(e) => selection.setAll(videos.map((v) => v.id), e.currentTarget.checked)} />
                <span class="visually-hidden">Tout sélectionner</span>
              </label>
            </th>
          {/if}
          <th>Vidéo</th>
          {#if context}<th>Client / projet</th>{/if}
          <th>Version</th><th>Tags</th><th>Activité</th>
        </tr>
      </thead>
      <tbody>
        {#each videos as video (video.id)}
          <tr class={['selectable', { 'is-selected': selection.has(video.id) }]}>
            {#if !readOnly()}
              <td class="table__check">
                <label class="select-box">
                  <input type="checkbox" checked={selection.has(video.id)} onchange={() => selection.toggle(video.id)} />
                  <span class="visually-hidden">Sélectionner {video.title}</span>
                </label>
              </td>
            {/if}
            <td class="cell-video">
              <span class="video-cell">
                <span class="video-cell__thumb">{#if video.thumbUrl}<img src={video.thumbUrl} alt="" loading="lazy" />{/if}</span>
                <span class="video-cell__text">
                  <a class="table__main" href="/admin/videos/{video.id}" onclick={followLink}>{video.title}</a>
                  <span class="table__sub mono">N° {video.number}{#if video.archived || video.parentArchived} · archivée{/if}{#if video.reviewsClosed} · révisions closes{/if}</span>
                </span>
              </span>
            </td>
            {#if context}
              <td class="cell-context">{video.clientName}<span class="table__sub">{video.projectName}</span></td>
            {/if}
            <td class="cell-version">
              {#if video.lastVersion}
                <span class="version-cell">
                  <span class="mono">V{video.lastVersion}</span>
                  {#if video.status}<span class="status status--{video.status}">{VERSION_STATUS[video.status]}</span>{:else}<span class="muted">non publiée</span>{/if}
                </span>
                {#if video.todoCount}<span class="table__sub">{plural(video.todoCount, 'révision')} à faire</span>{/if}
              {:else}
                <span class="muted">—</span>
              {/if}
            </td>
            <td class="cell-tags">{#if video.tags.length > 0}<span class="tags">{#each video.tags as tag (tag)}<span class="tag">{tag}</span>{/each}</span>{/if}</td>
            <td class="muted cell-date">{formatDate(video.lastActivityAt)}</td>
          </tr>
        {/each}
      </tbody>
    </table>
  </div>
{/if}

<ConfirmDialog
  bind:open={confirmArchive}
  title={possible.length > 1 ? `Archiver ${possible.length} vidéos ?` : 'Archiver la vidéo ?'}
  confirmLabel="Archiver"
  danger
  onConfirm={archive}
>
  {#if possible.length > 0}
    <p>
      Chaque vidéo garde une seule version (la dernière validée, à défaut la dernière publiée) et passe dans la bibliothèque du client.
      Seront supprimées définitivement : {plural(deletedVersions, 'autre version', 'autres versions')} et {plural(deletedRevisions, 'révision')}
      ({formatBytes(freed)} libérés).
    </p>
  {/if}
  {#if impossible.length > 0}
    <p>Sans version publiée, ne seront pas archivées : {impossible.map((p) => p.video.title).join(', ')}.</p>
  {/if}
</ConfirmDialog>

<style>
  .video-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 22px 18px;
    margin: 0;
    padding: 0;
    list-style: none;
  }

  .video-cell {
    display: flex;
    align-items: center;
    gap: 14px;
  }

  .video-cell__thumb {
    flex: none;
    width: 80px;
    aspect-ratio: 16 / 9;
    overflow: hidden;
    border-radius: var(--radius-sm);
    background: var(--surface-3);
  }

  .video-cell__thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .video-cell__text {
    display: flex;
    flex-direction: column;
    min-width: 0;
  }

  .version-cell {
    display: inline-flex;
    align-items: center;
    gap: 8px;
  }

  /* Phone: each video is a card, nothing cut (audit UI-001). The title on the
     first line, then client and project, version and status, tags and date. */
  @media (max-width: 600px) {
    .cell-video {
      flex: 1 1 0;
      min-width: 0;
    }

    .cell-context,
    .cell-version {
      flex: 1 1 100%;
      min-width: 0;
    }

    .cell-context {
      font-size: 13px;
    }

    .cell-context .table__sub {
      display: inline;
    }

    .cell-context .table__sub::before {
      content: ' · ';
    }

    .version-cell {
      flex-wrap: wrap;
    }

    .cell-tags:empty {
      display: none;
    }

    .cell-date {
      margin-left: auto;
      font-size: 12px;
    }

    .video-cell__thumb {
      width: 64px;
    }
  }
</style>
