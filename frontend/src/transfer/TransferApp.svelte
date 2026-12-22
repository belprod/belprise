<script lang="ts">
  import { onMount } from 'svelte';
  import { readBoot } from '../lib/boot';
  import { formatBytes, formatLongDate, plural } from '../lib/format';
  import LinkIcon from './LinkIcon.svelte';
  import { LINK_LABELS, stillOnly } from './page';
  import type { TransferBoot } from './types';

  /** Download page of a transfer, or "Ce lien a expiré" (§5.18). */
  let {
    boot = readBoot<TransferBoot>(),
    preview = false,
    forceStill = null,
  }: {
    boot?: TransferBoot;
    /** Inside the admin's live preview */
    preview?: boolean;
    /** Preview: the telephone shows the still image */
    forceStill?: boolean | null;
  } = $props();

  const organization = $derived(boot.organization);
  const background = $derived(organization.background);

  let video = $state<HTMLVideoElement | null>(null);
  let paused = $state(false);
  // Telephones, data saving and reduced motion: the still image instead of the video.
  let detectedStill = $state(true);
  const still = $derived(forceStill ?? detectedStill);

  onMount(() => {
    const update = (): void => {
      detectedStill = stillOnly(window.matchMedia.bind(window), navigator);
    };
    update();
    const queries = [window.matchMedia('(max-width: 700px)'), window.matchMedia('(prefers-reduced-motion: reduce)')];
    queries.forEach((q) => q.addEventListener('change', update));
    return () => queries.forEach((q) => q.removeEventListener('change', update));
  });

  function togglePause(): void {
    if (!video) return;
    if (video.paused) {
      void video.play();
      paused = false;
    } else {
      video.pause();
      paused = true;
    }
  }
</script>

<div class={['transfer-page', { 'transfer-page--preview': preview }]}>
  <div class="backdrop" aria-hidden="true">
    {#if background.type === 'image' && background.imageUrl}
      <img class="backdrop__media" src={background.imageUrl} alt="" />
    {:else if background.type === 'video' && background.stillUrl}
      {#if still || !background.videoUrl}
        <img class="backdrop__media" src={background.stillUrl} alt="" />
      {:else}
        <video
          class="backdrop__media"
          bind:this={video}
          src={background.videoUrl}
          poster={background.stillUrl}
          autoplay
          muted
          loop
          playsinline
          disablepictureinpicture
          preload="auto"
        ></video>
      {/if}
    {/if}
  </div>

  {#if background.type === 'video' && !still && background.videoUrl}
    <button class="pause" type="button" onclick={togglePause} aria-pressed={paused}>
      {paused ? 'Lire le fond' : 'Mettre le fond en pause'}
    </button>
  {/if}

  <main class="panel" id="contenu">
    <header class="panel__head">
      {#if organization.logoUrl}
        <img class="panel__logo" src={organization.logoUrl} alt={organization.name} />
      {/if}
      <p class="panel__from">
        {boot.page === 'transfer' ? 'Fichiers envoyés par' : 'Transfert de'} <strong>{organization.name}</strong>
      </p>
    </header>

    {#if boot.page === 'transfer'}
      {const transfer = $derived(boot.transfer)}
      {#if organization.welcomeText}<p class="welcome">{organization.welcomeText}</p>{/if}
      <h1 class="title">{transfer.title}</h1>
      {#if transfer.message}<p class="message">{transfer.message}</p>{/if}
      <p class="meta">
        {plural(transfer.files.length, 'fichier')} · {formatBytes(transfer.size)} · disponible jusqu’au
        <strong>{formatLongDate(transfer.expiresAt)}</strong>
      </p>

      {#if transfer.zipUrl}
        <a class="button button--primary" href={transfer.zipUrl} download>
          Tout télécharger <span class="button__hint">(ZIP, {formatBytes(transfer.size)})</span>
        </a>
      {/if}

      <ul class="files">
        {#each transfer.files as file (file.path)}
          <li class="file">
            <span class="file__name">
              {#if file.path.includes('/')}<span class="file__dir">{file.path.slice(0, file.path.lastIndexOf('/') + 1)}</span>{/if}{file.path.split('/').pop()}
            </span>
            <span class="file__size">{formatBytes(file.size)}</span>
            <a
              class={['button', { 'button--primary': !transfer.zipUrl }]}
              href={file.url}
              download
              aria-label="Télécharger {file.path}">Télécharger</a
            >
          </li>
        {/each}
      </ul>
      <p class="hint">Un téléchargement interrompu reprend là où il s’est arrêté. L’archive ZIP, elle, se relance depuis le début.</p>
    {:else}
      <h1 class="title">Ce lien a expiré</h1>
      <p class="message">
        Les fichiers de ce transfert ont été effacés le {formatLongDate(boot.expiredAt)}.
        Contactez {organization.name} pour qu’un nouveau lien vous soit envoyé.
      </p>
    {/if}

    {#if organization.links.length}
      <ul class="links" aria-label="Liens de {organization.name}">
        {#each organization.links as link, i (i)}
          <li>
            <a class="link" href={link.url} target="_blank" rel="noopener noreferrer" title={link.type === 'other' ? link.label : LINK_LABELS[link.type]}>
              <LinkIcon type={link.type} />
              <span class={{ 'visually-hidden': link.type !== 'other' && link.type !== 'website' }}>
                {link.type === 'other' ? link.label : LINK_LABELS[link.type]}
              </span>
            </a>
          </li>
        {/each}
      </ul>
    {/if}

    <footer class="signature">
      <span class="wordmark">belprise<span class="wordmark__dot">.</span></span> · propulsé par
      <a href="https://belprod.fr" target="_blank" rel="noopener noreferrer">belprod</a>
    </footer>
  </main>
</div>

<style>
  .transfer-page {
    --muted: color-mix(in srgb, var(--client-text) 72%, var(--client-bg));
    --line: color-mix(in srgb, var(--client-text) 16%, var(--client-bg));
    --icon-cut: var(--client-bg);
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 100svh;
    padding: clamp(16px, 5vw, 56px) clamp(12px, 4vw, 40px);
    background: var(--client-bg);
    color: var(--client-text);
    isolation: isolate;
  }

  .transfer-page--preview {
    min-height: 100%;
  }

  .backdrop {
    position: fixed;
    inset: 0;
    z-index: -1;
    overflow: hidden;
  }

  .transfer-page--preview .backdrop {
    position: absolute;
  }

  .transfer-page--preview .pause {
    position: absolute;
  }

  .backdrop__media {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .pause {
    position: fixed;
    right: 16px;
    bottom: 16px;
    min-height: 44px;
    padding: 8px 14px;
    border: 1px solid var(--line);
    border-radius: 999px;
    background: var(--client-bg);
    color: var(--client-text);
    font: inherit;
    font-size: 13px;
    cursor: pointer;
  }

  .panel {
    display: flex;
    flex-direction: column;
    gap: 16px;
    width: 100%;
    max-width: 640px;
    padding: clamp(22px, 5vw, 40px);
    border: 1px solid var(--line);
    border-radius: var(--radius-lg);
    background: var(--client-bg);
    box-shadow: 0 24px 80px rgb(0 0 0 / 0.35);
  }

  .panel__head {
    display: flex;
    flex-direction: column;
    gap: 14px;
  }

  .panel__logo {
    max-width: 180px;
    max-height: 48px;
    object-fit: contain;
    object-position: left;
  }

  .panel__from,
  .meta,
  .hint {
    color: var(--muted);
    font-size: 14px;
  }

  .hint {
    font-size: 12px;
  }

  .welcome,
  .message {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
  }

  .title {
    font-family: var(--font-display);
    font-weight: 400;
    font-size: clamp(28px, 6vw, 44px);
    line-height: 1.1;
    overflow-wrap: anywhere;
  }

  .files {
    display: flex;
    flex-direction: column;
    max-height: min(50vh, 480px);
    margin: 0;
    padding: 0;
    overflow: auto;
    list-style: none;
    border-top: 1px solid var(--line);
  }

  .file {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--line);
  }

  .file__name {
    flex: 1 1 200px;
    min-width: 0;
    overflow-wrap: anywhere;
    font-size: 14px;
  }

  .file__dir {
    color: var(--muted);
  }

  .file__size {
    color: var(--muted);
    font-size: 13px;
    white-space: nowrap;
  }

  .button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 44px;
    padding: 8px 16px;
    border: 1px solid var(--line);
    border-radius: var(--radius-md);
    color: var(--client-text);
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
  }

  .button:hover {
    border-color: var(--client-text);
  }

  .button:focus-visible,
  .link:focus-visible,
  .pause:focus-visible {
    outline: 2px solid var(--client-accent);
    outline-offset: 2px;
  }

  .button--primary {
    border-color: var(--client-accent);
    background: var(--client-accent);
    color: var(--client-on-accent);
  }

  .button__hint {
    font-weight: 400;
    opacity: 0.85;
  }

  .links {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin: 0;
    padding: 0;
    list-style: none;
  }

  .link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-width: 44px;
    min-height: 44px;
    padding: 0 12px;
    justify-content: center;
    border: 1px solid var(--line);
    border-radius: 999px;
    color: var(--client-text);
    font-size: 13px;
    text-decoration: none;
  }

  .link:hover {
    border-color: var(--client-text);
  }

  .signature {
    color: var(--muted);
    font-size: 13px;
    text-align: center;
  }

  .signature :global(.wordmark) {
    color: var(--client-text);
  }

  .signature a {
    color: inherit;
  }
</style>
