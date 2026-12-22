<script lang="ts">
  import type { PageLinkType } from './types';

  /** Icons drawn in belprise: nothing is loaded from the social networks (§5.18). */
  let { type }: { type: PageLinkType } = $props();
</script>

<svg class="icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">
  {#if type === 'website'}
    <circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.8" />
    <path d="M3 12h18M12 3c2.6 2.6 3.8 5.6 3.8 9s-1.2 6.4-3.8 9c-2.6-2.6-3.8-5.6-3.8-9S9.4 5.6 12 3z" fill="none" stroke="currentColor" stroke-width="1.8" />
  {:else if type === 'instagram'}
    <rect x="3.5" y="3.5" width="17" height="17" rx="5" fill="none" stroke="currentColor" stroke-width="1.8" />
    <circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="1.8" />
    <circle cx="17" cy="7" r="1.2" fill="currentColor" />
  {:else if type === 'linkedin'}
    <rect x="3" y="3" width="18" height="18" rx="3" fill="currentColor" />
    <path d="M7.5 10v7M7.5 7.2v.1M11 17v-4.2c0-1.6 1-2.8 2.5-2.8S16 11.2 16 12.8V17M11 10v7" fill="none" stroke="var(--icon-cut, #fff)" stroke-width="1.9" stroke-linecap="round" />
  {:else if type === 'facebook'}
    <circle cx="12" cy="12" r="9.5" fill="currentColor" />
    <path d="M13.2 20v-6.5h2.2l.4-2.6h-2.6V9.3c0-.8.3-1.3 1.4-1.3h1.3V5.7c-.6-.1-1.3-.2-2-.2-2 0-3.3 1.2-3.3 3.4v2H8.4v2.6h2.2V20" fill="var(--icon-cut, #fff)" />
  {:else if type === 'youtube'}
    <rect x="2" y="5" width="20" height="14" rx="4" fill="currentColor" />
    <path d="M10 9v6l5-3z" fill="var(--icon-cut, #fff)" />
  {:else if type === 'vimeo'}
    <path d="M3 8.5l1 1.3c1-.7 1.6-1 1.9-.6.8 1 2 7.6 3.7 8.6 1.7 1 3.6-1 6-4.6 2.4-3.6 4-6.9 2.8-8.4-1.4-1.6-4.3.1-5.3 3.2 1.6-1 2.8-.7 2.4 1.2-.5 2.4-2.9 5.3-3.6 4.6-.7-.7-1.3-6.6-2.6-8-1.4-1.4-4.6 1.3-6.3 2.7z" fill="currentColor" />
  {:else if type === 'tiktok'}
    <path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" />
    <path d="M14 3c.4 2.6 2.2 4.4 5 4.6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" />
  {:else if type === 'x'}
    <path d="M4 4l16 16M20 4L4 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" />
  {:else if type === 'behance'}
    <path d="M3 7h5a2.5 2.5 0 0 1 0 5H3zM3 12h5.5a2.5 2.5 0 0 1 0 5H3zM3 7v10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
    <path d="M14 14.5h7a3.5 3.5 0 1 0-1 2.5M15 7.5h5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
  {:else}
    <path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
  {/if}
</svg>

<style>
  .icon {
    flex: none;
  }
</style>
