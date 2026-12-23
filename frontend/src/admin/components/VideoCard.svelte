<script lang="ts">
  import { formatRelative } from '../../lib/format';
  import { followLink } from '../../lib/router.svelte';
  import { VERSION_STATUS } from '../status';
  import type { Video } from '../types';

  // Thumbnail card of a video (3.3): picture, status, duration, n°, title, what is left to do.
  let {
    video,
    context = '',
    selected = null,
    onToggle,
  }: {
    video: Video;
    /** Client · project, when the list mixes them */
    context?: string;
    /** null: no check box */
    selected?: boolean | null;
    onToggle?: () => void;
  } = $props();

  function clock(seconds: number): string {
    const total = Math.round(seconds);
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = String(total % 60).padStart(2, '0');
    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
  }

  const meta = $derived(
    [
      video.lastVersion ? `V${video.lastVersion}` : 'Aucune version',
      video.reviewsClosed ? 'révisions closes' : video.todoCount ? `${video.todoCount} à faire` : '',
      formatRelative(video.lastActivityAt),
    ]
      .filter(Boolean)
      .join(' · '),
  );
</script>

<div class={['card', 'selectable', { 'card--selected': selected }]}>
  <a class="card__link" href="/admin/videos/{video.id}" onclick={followLink}>
    <span class="card__thumb">
      {#if video.thumbUrl}<img src={video.thumbUrl} alt="" loading="lazy" />{/if}
      {#if video.status}<span class="card__status status status--{video.status}">{VERSION_STATUS[video.status]}</span>{/if}
      {#if video.durationSeconds}<span class="card__duration mono">{clock(video.durationSeconds)}</span>{/if}
    </span>
    <span class="card__title"><span class="card__number mono">N° {video.number}</span> {video.title}</span>
    {#if context}<span class="card__meta">{context}</span>{/if}
    <span class="card__meta">{meta}</span>
  </a>
  {#if selected !== null}
    <label class="card__check select-box">
      <input type="checkbox" checked={selected} onchange={() => onToggle?.()} />
      <span class="visually-hidden">Sélectionner {video.title}</span>
    </label>
  {/if}
</div>

<style>
  .card {
    position: relative;
    min-width: 0;
  }

  .card__link {
    display: flex;
    flex-direction: column;
    gap: 6px;
    color: inherit;
    text-decoration: none;
  }

  .card__thumb {
    position: relative;
    display: block;
    aspect-ratio: 16 / 9;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: var(--surface-3);
  }

  .card--selected .card__thumb {
    border-color: var(--accent);
    box-shadow: 0 0 0 1px var(--accent);
  }

  .card__link:hover .card__thumb {
    border-color: var(--border-strong);
  }

  .card__thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .card__status {
    position: absolute;
    left: 8px;
    top: 8px;
    background: rgb(10 10 11 / 0.82);
  }

  .card__duration {
    position: absolute;
    right: 8px;
    bottom: 8px;
    padding: 2px 6px;
    border-radius: 4px;
    background: rgb(10 10 11 / 0.78);
    font-size: 11px;
  }

  .card__title {
    font-size: 14.5px;
    font-weight: 500;
    overflow-wrap: anywhere;
  }

  .card__number {
    margin-right: 4px;
    font-size: 11px;
    color: var(--text-muted);
  }

  .card__meta {
    font-size: 12.5px;
    color: var(--text-muted);
  }

  .card__check {
    position: absolute;
    top: 8px;
    right: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: var(--radius-sm);
    background: rgb(10 10 11 / 0.72);
  }
</style>
