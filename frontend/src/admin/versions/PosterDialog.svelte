<script lang="ts">
  import { framesToTimecode } from '../../lib/timecode';
  import Player from '../../player/Player.svelte';
  import ConfirmDialog from '../components/ConfirmDialog.svelte';
  import { captureFrame, frameTime } from '../media/images';
  import { uploadImages, versionFileUrl } from '../media/versions';
  import type { Version } from '../types';

  let { open = $bindable(false), version, onSaved }: { open?: boolean; version: Version; onSaved: (v: Version) => void } = $props();

  const rate = $derived({ num: version.fpsNum ?? 25, den: version.fpsDen ?? 1, dropFrame: version.dropFrame });
  let player = $state<Player | null>(null);
  let frame = $state(0);
  const timecode = $derived(framesToTimecode(version.startFrame + frame, rate));

  $effect(() => {
    if (open) frame = version.posterFrame ?? 0;
  });

  // Browsing happens in the 720p playback version (light, smooth on a long
  // video); the picture is then taken from the master at the same frame.
  async function save(): Promise<void> {
    player?.stop();
    const chosen = frame;
    const { poster, thumb } = await captureFrame(versionFileUrl(version.id), frameTime(chosen, rate));
    onSaved(await uploadImages(version.id, { poster, thumb, posterFrame: chosen }));
  }
</script>

<ConfirmDialog bind:open wide title="Image de couverture" confirmLabel="Utiliser cette image" onConfirm={save}>
  <p>Placez la vidéo sur l’image voulue (boutons ‹ › : image par image), puis validez. L’image est prise dans le master, en pleine qualité.</p>
  {#if open && version.videoUrl && version.durationFrames}
    <div class="poster-player">
      <Player
        bind:this={player}
        src={version.videoUrl}
        hls={version.hlsUrl}
        quality="proxy"
        poster={version.posterUrl}
        sprite={version.sprite && version.spriteUrl ? { url: version.spriteUrl, ...version.sprite } : null}
        {rate}
        startFrame={version.startFrame}
        durationFrames={version.durationFrames}
        initialFrame={version.posterFrame ?? 0}
        shortcuts={false}
        onFrame={(f) => (frame = f)}
      />
    </div>
    <p class="mono">{timecode}</p>
  {/if}
</ConfirmDialog>

<style>
  .poster-player {
    margin: 12px 0 8px;
  }
</style>
