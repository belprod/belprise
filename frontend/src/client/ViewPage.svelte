<script lang="ts">
  import Player from '../player/Player.svelte';
  import type { PublicVersion, VideoInfo } from './types';

  let { video, versions }: { video: VideoInfo; versions: PublicVersion[] } = $props();

  const shown = $derived(versions[0] ?? null);

  // The whole player (image and controls) fits in the space left by the window: no scrolling to reach the controls.
  const SCREEN_RATIO = 16 / 9; // the player's screen is always 16:9 (letterboxed inside)
  const PLAYER_GAP = 10; // gap between screen and controls in Player.svelte
  let stageWidth = $state(0);
  let stageHeight = $state(0);
  let controlsHeight = $state(90);
  let box = $state<HTMLDivElement | null>(null);

  $effect(() => {
    const controls = box?.querySelector<HTMLElement>('.controls');
    if (!controls) return;
    const observer = new ResizeObserver(() => (controlsHeight = controls.offsetHeight + PLAYER_GAP));
    observer.observe(controls);
    return () => observer.disconnect();
  });

  const playerWidth = $derived(
    stageWidth === 0 ? null : Math.floor(Math.max(Math.min(stageWidth, 280), Math.min(stageWidth, (stageHeight - controlsHeight) * SCREEN_RATIO))),
  );
</script>

<div class="view">
  <h1 class="client-title view__title">{video.title}</h1>
  {#if shown}
    <div class="view__stage" bind:clientWidth={stageWidth} bind:clientHeight={stageHeight}>
      <div class="view__player" bind:this={box} style:width={playerWidth === null ? undefined : `${playerWidth}px`}>
        <Player
          src={shown.videoUrl}
          hls={shown.hlsUrl ?? null}
          original={shown.original ?? null}
          poster={shown.posterUrl}
          sprite={shown.sprite}
          rate={{ num: shown.fpsNum, den: shown.fpsDen, dropFrame: shown.dropFrame }}
          startFrame={shown.startFrame}
          durationFrames={shown.durationFrames}
        />
      </div>
    </div>
  {:else}
    <div class="client-placeholder">Cette vidéo n’est pas encore disponible.</div>
  {/if}
</div>

<style>
  .view {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-height: 0;
  }

  .client-title.view__title {
    font-size: clamp(24px, 3vw, 36px);
    text-align: center;
  }

  .view__stage {
    flex: 1;
    display: flex;
    justify-content: center;
    align-items: flex-start;
    min-height: 0;
  }

  .view__player {
    width: 100%;
    max-width: 100%;
  }

  /* Short windows (telephone held sideways): the stage takes the whole window height,
     the page scrolls past the title once and the player is then entirely visible. */
  @media (max-height: 540px) {
    .view__stage {
      flex: none;
      height: 100svh;
      padding: 8px 0;
    }
  }
</style>
