<script lang="ts" module>
  /** Stroke icons of the administration (16 × 16 grid, currentColor). */
  const PATHS = {
    plus: 'M8 3v10M3 8h10',
    upload: 'M8 10.5V2.5M5 5.5l3-3 3 3M2.5 11v2.5h11V11',
    download: 'M8 2.5v8M5 7.5l3 3 3-3M2.5 13.5h11',
    open: 'M9.5 2.5h4v4M13.5 2.5 7.5 8.5M12.5 9.5v4h-10v-10h4',
    lock: 'M3.5 7.5h9v6h-9zM5.5 7.5V5.5a2.5 2.5 0 0 1 5 0v2',
    unlock: 'M3.5 7.5h9v6h-9zM5.5 7.5V5.5a2.5 2.5 0 0 1 4.9-.7',
    grid: 'M2.5 2.5h4.5v4.5H2.5zM9 2.5h4.5v4.5H9zM2.5 9h4.5v4.5H2.5zM9 9h4.5v4.5H9z',
    list: 'M2.5 4h11M2.5 8h11M2.5 12h11',
    archive: 'M2 3h12v3H2zM3 6v7.5h10V6M6.5 9h3',
    image: 'M2 3h12v10H2zM2.5 11.5l3.5-3.5 2.5 2.5 1.5-1.5 3.5 3',
    pencil: 'M11 2.5 13.5 5 5.5 13H3v-2.5z',
    folder: 'M1.5 4h4.5l1.2 1.5h7.3v7.5h-13z',
    film: 'M2 3.5h12v9H2zM6.5 6v4l3.5-2z',
    brush: 'M10 2.5 13.5 6 8 11.5 4.5 8zM4.5 8 2.5 13.5 8 11.5',
    chevron: 'M4 6l4 4 4-4',
    close: 'M4 4l8 8M12 4l-8 8',
    copy: 'M5.5 5.5h8v8h-8zM10.5 5.5v-3h-8v8h3',
    user: 'M8 8a2.75 2.75 0 1 0 0-5.5A2.75 2.75 0 0 0 8 8zM2.5 14c.6-2.8 2.8-4.3 5.5-4.3s4.9 1.5 5.5 4.3',
    sliders: 'M2.5 4.5h11M2.5 11.5h11M5.5 3v3M10.5 10v3',
    trash: 'M2.5 4h11M6 4V2.5h4V4M4 4l.7 9.5h6.6L12 4',
  } as const;

  export type IconName = keyof typeof PATHS | 'more';
</script>

<script lang="ts">
  let { name, size = 16 }: { name: IconName; size?: number } = $props();
</script>

<svg class="icon" width={size} height={size} viewBox="0 0 16 16" aria-hidden="true">
  {#if name === 'more'}
    <circle cx="3.5" cy="8" r="1.3" fill="currentColor" />
    <circle cx="8" cy="8" r="1.3" fill="currentColor" />
    <circle cx="12.5" cy="8" r="1.3" fill="currentColor" />
  {:else}
    <path d={PATHS[name]} fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
  {/if}
</svg>

<style>
  .icon {
    flex: none;
  }
</style>
