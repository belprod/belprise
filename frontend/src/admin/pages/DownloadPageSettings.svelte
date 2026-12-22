<script lang="ts">
  import { api, upload } from '../../lib/api';
  import { AA_TEXT, contrastRatio, formatRatio } from '../../lib/contrast';
  import { UserError, userMessage } from '../../lib/errors';
  import { formatBytes } from '../../lib/format';
  import TransferApp from '../../transfer/TransferApp.svelte';
  import { LINK_LABELS, onAccent } from '../../transfer/page';
  import type { DownloadPageInfo, PageLink, PageLinkType, TransferBoot } from '../../transfer/types';
  import { ChunkSender } from '../chunks';
  import ColorField from '../components/ColorField.svelte';
  import PageHead from '../components/PageHead.svelte';
  import { current } from '../current.svelte';
  import { fingerprint } from '../media/fingerprint';
  import { fileSource } from '../media/source';
  import { isDemo } from '../session';
  import type { DownloadPageSettings } from '../types';

  /** Réglages → Page de téléchargement (§5.18, administrator only). */
  const uid = $props.id();
  const MAX_LINKS = 8;
  const WELCOME_LENGTH = 300;
  const VIDEO_NAME = 'background';
  const demo = isDemo(current.session);

  let settings = $state<DownloadPageSettings | null>(null);
  let loadError = $state('');

  let bgColor = $state('#0a0a0b');
  let textColor = $state('#fafafa');
  let accentColor = $state('#e8515f');
  let background = $state<'color' | 'image' | 'video'>('color');
  let welcomeText = $state('');
  let links = $state<PageLink[]>([]);
  let saving = $state(false);
  let saved = $state(false);
  let formError = $state('');

  let fileBusy = $state('');
  let fileError = $state('');
  let videoProgress = $state<{ label: string; ratio: number } | null>(null);
  let device = $state<'desktop' | 'phone'>('desktop');

  const ratio = $derived(contrastRatio(textColor, bgColor));

  $effect(() => {
    api<DownloadPageSettings>('GET', '/api/admin/transfer-page')
      .then(fill)
      .catch((e) => (loadError = userMessage(e, 'Chargement impossible.')));
  });

  function fill(loaded: DownloadPageSettings): void {
    settings = loaded;
    bgColor = loaded.bgColor;
    textColor = loaded.textColor;
    accentColor = loaded.accentColor;
    background = loaded.background;
    welcomeText = loaded.welcomeText;
    links = loaded.links.map((l) => ({ ...l }));
  }

  /** What the recipient would see with the form as it is now. */
  const previewInfo = $derived.by((): DownloadPageInfo | null => {
    if (!settings) return null;
    const type = background === 'image' && settings.imageUrl ? 'image' : background === 'video' && settings.videoUrl && settings.stillUrl ? 'video' : 'color';
    return {
      ...settings.preview,
      background: {
        type,
        imageUrl: type === 'image' ? settings.imageUrl : null,
        videoUrl: type === 'video' ? settings.videoUrl : null,
        stillUrl: type === 'video' ? settings.stillUrl : null,
      },
      welcomeText,
      links: links.filter((l) => l.url.startsWith('https://')),
    };
  });

  const previewBoot = $derived.by((): TransferBoot | null =>
    previewInfo === null
      ? null
      : {
          page: 'transfer',
          organization: previewInfo,
          transfer: {
            title: 'Rushes — jour 1',
            message: 'Bonjour, voici les fichiers du tournage.',
            size: 4_830_000_000,
            expiresAt: new Date(Date.now() + 30 * 86_400_000).toISOString(),
            files: [
              { path: 'Rushes/A001_C003.mov', size: 4_200_000_000, url: '#' },
              { path: 'Rushes/Son/A001.wav', size: 630_000_000, url: '#' },
            ],
            zipUrl: '#',
          },
        },
  );

  async function save(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    saving = true;
    saved = false;
    formError = '';
    try {
      fill(await api<DownloadPageSettings>('PATCH', '/api/admin/transfer-page', { bgColor, textColor, accentColor, background, welcomeText, links }));
      saved = true;
    } catch (e) {
      formError = userMessage(e, 'Enregistrement impossible.');
    } finally {
      saving = false;
    }
  }

  async function sendFile(kind: 'logo' | 'image' | 'still', file: File | Blob, name: string): Promise<void> {
    fileBusy = kind;
    fileError = '';
    try {
      const form = new FormData();
      form.append(kind, file, name);
      fill(await upload<DownloadPageSettings>(`/api/admin/transfer-page/${kind}`, form));
    } catch (e) {
      fileError = userMessage(e, 'Envoi impossible.');
    } finally {
      fileBusy = '';
    }
  }

  async function remove(kind: 'logo' | 'image' | 'video'): Promise<void> {
    fileBusy = kind;
    fileError = '';
    try {
      fill(await api<DownloadPageSettings>('DELETE', `/api/admin/transfer-page/${kind}`));
    } catch (e) {
      fileError = userMessage(e, 'Suppression impossible.');
    } finally {
      fileBusy = '';
    }
  }

  function picked(event: Event & { currentTarget: HTMLInputElement }): File | null {
    const file = event.currentTarget.files?.[0] ?? null;
    event.currentTarget.value = '';
    return file;
  }

  /** Checks the video, prepares it here or sends it to the server, then sends it in chunks. */
  async function sendVideo(file: File): Promise<void> {
    if (!settings) return;
    fileBusy = 'video';
    fileError = '';
    try {
      videoProgress = { label: 'Analyse…', ratio: 0 };
      const [{ analyzeMaster }, bg] = await Promise.all([import('../media/analyze'), import('../media/background')]);
      const info = await analyzeMaster(fileSource(file));
      const refused = bg.refusal(info, file.size);
      if (refused) throw new UserError(refused);

      let toSend: File = file;
      if (settings.encoding === 'browser') {
        videoProgress = { label: 'Préparation de la vidéo affichée…', ratio: 0 };
        toSend = await bg.encodeBackground(file, (r) => (videoProgress = { label: 'Préparation de la vidéo affichée…', ratio: r }));
        // The still image first: the page switches to the video once both are there.
        videoProgress = { label: 'Image fixe…', ratio: 1 };
        await sendFile('still', await bg.captureStill(toSend), 'still.jpg');
        fileBusy = 'video';
      }

      videoProgress = { label: 'Envoi…', ratio: 0 };
      const print = await fingerprint({ ...fileSource(toSend), name: VIDEO_NAME });
      const started = await api<DownloadPageSettings>('POST', '/api/admin/transfer-page/video', { size: toSend.size, fingerprint: print });
      await new ChunkSender().send({
        file: toSend,
        received: started.video.bytesReceived,
        url: (offset) => `/api/admin/transfer-page/video?offset=${offset}`,
        status: async () => (await api<DownloadPageSettings>('GET', '/api/admin/transfer-page')).video.bytesReceived,
        onProgress: (sent) => (videoProgress = { label: `Envoi… ${formatBytes(sent)} / ${formatBytes(toSend.size)}`, ratio: sent / toSend.size }),
        onOffline: (offline) => {
          if (offline) videoProgress = { label: 'Connexion perdue : reprise automatique…', ratio: videoProgress?.ratio ?? 0 };
        },
        cancelled: () => false,
      });
      fill(await api<DownloadPageSettings>('POST', '/api/admin/transfer-page/video/complete'));
    } catch (e) {
      fileError = userMessage(e, 'La vidéo n’a pas pu être envoyée.');
    } finally {
      videoProgress = null;
      fileBusy = '';
    }
  }

  async function chooseStill(file: File): Promise<void> {
    await sendFile('still', file, file.name);
  }

  function move(index: number, delta: number): void {
    const next = [...links];
    const [item] = next.splice(index, 1);
    next.splice(index + delta, 0, item!);
    links = next;
  }

  const VIDEO_STATES = {
    uploading: 'Envoi interrompu : choisissez à nouveau la vidéo pour reprendre.',
    queued: 'En attente de préparation sur le serveur (tâche planifiée). Le fond actuel reste affiché d’ici là.',
    running: 'Préparation en cours sur le serveur…',
    failed: 'La préparation a échoué.',
  } as const;
</script>

<PageHead eyebrow="Transferts" title="Page de téléchargement" />

{#if loadError}
  <p class="form-error" role="alert">{loadError}</p>
{:else if settings === null}
  <p class="loading">Chargement…</p>
{:else}
  <p class="intro">
    Une seule page pour tous vos transferts, et pour la page « Ce lien a expiré ». Vos destinataires y voient vos couleurs, votre fond et vos liens.
  </p>
  <div class="layout">
    <div class="settings">
      <section class="panel" aria-labelledby="{uid}-logo">
        <h2 class="panel__title" id="{uid}-logo">Logo</h2>
        {#if settings.logoUrl}
          <img class="logo" src={settings.logoUrl} alt="Logo de la page de téléchargement" />
        {:else}
          <p class="panel__text">Sans logo propre, la page reprend celui de l’organisation.</p>
        {/if}
        {#if !demo}
          <div class="form-actions">
            <label class="btn btn--small file-button">
              {settings.logoUrl ? 'Changer le logo' : 'Choisir un logo'}
              <input class="visually-hidden" type="file" accept=".svg,.png,.webp,image/svg+xml,image/png,image/webp" disabled={fileBusy !== ''}
                onchange={(e) => { const f = picked(e); if (f) void sendFile('logo', f, f.name); }} />
            </label>
            {#if settings.logoUrl}
              <button class="btn btn--small" type="button" disabled={fileBusy !== ''} onclick={() => remove('logo')}>Retirer</button>
            {/if}
          </div>
          <p class="field__hint">SVG, PNG ou WebP, 2 Mo au plus.</p>
        {/if}
      </section>

      <form class="panel" onsubmit={save} novalidate>
        <h2 class="panel__title">Couleurs, fond et liens</h2>
        <div class="colors">
          <ColorField label="Fond" bind:value={bgColor} />
          <ColorField label="Texte" bind:value={textColor} />
          <ColorField label="Accent" bind:value={accentColor} />
        </div>
        {#if ratio < AA_TEXT}
          <p class="warning" role="status">Contraste texte / fond de {formatRatio(ratio)} : il faut au moins 4,5:1 pour une lecture confortable.</p>
        {/if}

        <fieldset class="choice">
          <legend class="field__label">Fond de page</legend>
          {#each [['color', 'Couleur'], ['image', 'Image'], ['video', 'Vidéo']] as [value, label] (value)}
            <label class="check choice__item"><input type="radio" name="background" {value} bind:group={background} /> {label}</label>
          {/each}
        </fieldset>

        {#if background === 'image'}
          <div class="media-box">
            {#if settings.imageUrl}
              <img class="thumb" src={settings.imageUrl} alt="Fond actuel" />
            {:else}
              <p class="panel__text">Aucune image : la couleur de fond s’affiche.</p>
            {/if}
            {#if !demo}
              <div class="form-actions">
                <label class="btn btn--small file-button">
                  {settings.imageUrl ? 'Changer l’image' : 'Choisir une image'}
                  <input class="visually-hidden" type="file" accept=".jpg,.jpeg,.webp,image/jpeg,image/webp" disabled={fileBusy !== ''}
                    onchange={(e) => { const f = picked(e); if (f) void sendFile('image', f, f.name); }} />
                </label>
                {#if settings.imageUrl}
                  <button class="btn btn--small" type="button" disabled={fileBusy !== ''} onclick={() => remove('image')}>Retirer</button>
                {/if}
              </div>
              <p class="field__hint">JPEG ou WebP, 10 Mo au plus. L’image est recadrée pour couvrir l’écran.</p>
            {/if}
          </div>
        {:else if background === 'video'}
          <div class="media-box">
            {#if settings.stillUrl}
              <img class="thumb" src={settings.stillUrl} alt="Vidéo de fond, première vue" />
            {/if}
            {#if settings.video.state}
              <p class={['panel__text', { 'form-error': settings.video.state === 'failed' }]} role="status">
                {VIDEO_STATES[settings.video.state]}{settings.video.error ? ` ${settings.video.error}` : ''}
              </p>
            {:else if !settings.videoUrl}
              <p class="panel__text">Aucune vidéo : la couleur de fond s’affiche.</p>
            {/if}
            {#if videoProgress}
              <div class="progress" role="progressbar" aria-label={videoProgress.label} aria-valuemin="0" aria-valuemax="100" aria-valuenow={Math.round(videoProgress.ratio * 100)}>
                <span style:width="{videoProgress.ratio * 100}%"></span>
              </div>
              <p class="panel__text" role="status">{videoProgress.label}</p>
            {/if}
            {#if !demo}
              <div class="form-actions">
                <label class="btn btn--small file-button">
                  {settings.videoUrl ? 'Changer la vidéo' : 'Choisir une vidéo'}
                  <input class="visually-hidden" type="file" accept=".mp4,.mov,video/mp4,video/quicktime" disabled={fileBusy !== ''}
                    onchange={(e) => { const f = picked(e); if (f) void sendVideo(f); }} />
                </label>
                {#if settings.videoUrl}
                  <label class="btn btn--small file-button">
                    Choisir l’image fixe
                    <input class="visually-hidden" type="file" accept=".jpg,.jpeg,.webp,image/jpeg,image/webp" disabled={fileBusy !== ''}
                      onchange={(e) => { const f = picked(e); if (f) void chooseStill(f); }} />
                  </label>
                {/if}
                {#if settings.videoUrl || settings.video.state}
                  <button class="btn btn--small" type="button" disabled={fileBusy !== ''} onclick={() => remove('video')}>Retirer</button>
                {/if}
              </div>
              <p class="field__hint">
                MP4 ou MOV en H.264, 1080p, 60 secondes et 500 Mo au plus. belprise prépare la version affichée (sans son, environ 3 Mbit/s)
                {settings.encoding === 'server' ? 'sur le serveur' : 'dans votre navigateur : laissez la page ouverte'}. Sur téléphone, l’image fixe la remplace.
              </p>
            {/if}
          </div>
        {/if}
        {#if fileError}<p class="form-error" role="alert">{fileError}</p>{/if}

        <div class="field">
          <label class="field__label" for="{uid}-welcome">Texte d’accueil <span class="muted">(facultatif)</span></label>
          <textarea class="input textarea" id="{uid}-welcome" maxlength={WELCOME_LENGTH} bind:value={welcomeText}></textarea>
        </div>

        <fieldset class="links">
          <legend class="field__label">Liens ({links.length} / {MAX_LINKS})</legend>
          {#each links as link, i (i)}
            <div class="link-row">
              <label class="visually-hidden" for="{uid}-type-{i}">Type du lien {i + 1}</label>
              <select class="select" id="{uid}-type-{i}" bind:value={link.type}>
                {#each Object.entries(LINK_LABELS) as [value, label] (value)}
                  <option {value}>{label}</option>
                {/each}
              </select>
              <label class="visually-hidden" for="{uid}-url-{i}">Adresse du lien {i + 1}</label>
              <input class="input link-row__url" id="{uid}-url-{i}" type="url" placeholder="https://" bind:value={link.url} />
              {#if link.type === 'other'}
                <label class="visually-hidden" for="{uid}-label-{i}">Libellé du lien {i + 1}</label>
                <input class="input link-row__label" id="{uid}-label-{i}" maxlength="40" placeholder="Libellé" bind:value={link.label} />
              {/if}
              <span class="link-row__actions">
                <button class="btn btn--small" type="button" disabled={i === 0} aria-label="Monter le lien {i + 1}" onclick={() => move(i, -1)}>↑</button>
                <button class="btn btn--small" type="button" disabled={i === links.length - 1} aria-label="Descendre le lien {i + 1}" onclick={() => move(i, 1)}>↓</button>
                <button class="btn btn--small" type="button" aria-label="Retirer le lien {i + 1}" onclick={() => (links = links.filter((_, j) => j !== i))}>Retirer</button>
              </span>
            </div>
          {/each}
          {#if links.length < MAX_LINKS}
            <button class="btn btn--small links__add" type="button" onclick={() => (links = [...links, { type: 'website' as PageLinkType, url: 'https://', label: '' }])}>Ajouter un lien</button>
          {/if}
          <p class="field__hint">Adresses en https:// seulement. Les icônes sont dessinées dans belprise : rien n’est chargé depuis les réseaux sociaux.</p>
        </fieldset>

        {#if formError}<p class="form-error" role="alert">{formError}</p>{/if}
        <div class="form-actions">
          <button class="btn btn--primary" type="submit" disabled={saving}>Enregistrer</button>
          <span class="saved" role="status">{saved ? 'Enregistré' : ''}</span>
        </div>
      </form>
    </div>

    <section class="preview-panel" aria-labelledby="{uid}-preview">
      <div class="preview-head">
        <h2 class="panel__title" id="{uid}-preview">Aperçu</h2>
        <div class="segmented" role="group" aria-label="Appareil de l’aperçu">
          <button class="btn btn--small" type="button" aria-pressed={device === 'desktop'} onclick={() => (device = 'desktop')}>Ordinateur</button>
          <button class="btn btn--small" type="button" aria-pressed={device === 'phone'} onclick={() => (device = 'phone')}>Téléphone</button>
        </div>
      </div>
      {#if previewBoot}
        <div
          class={['preview', `preview--${device}`]}
          style:--client-bg={bgColor}
          style:--client-text={textColor}
          style:--client-accent={accentColor}
          style:--client-on-accent={onAccent(accentColor, contrastRatio)}
        >
          <!-- Inert inside the scrolling frame: its links do nothing, but the wheel still scrolls it. -->
          <div class="preview__page" inert>
            {#key device}
              <TransferApp boot={previewBoot} preview forceStill={device === 'phone'} />
            {/key}
          </div>
        </div>
      {/if}
    </section>
  </div>
{/if}

<style>
  .intro {
    margin-bottom: 20px;
    color: var(--text-muted);
    max-width: 70ch;
  }

  .layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr);
    gap: 20px;
    align-items: start;
  }

  @media (max-width: 1100px) {
    .layout {
      grid-template-columns: minmax(0, 1fr);
    }
  }

  .settings {
    display: flex;
    flex-direction: column;
    gap: 16px;
  }

  .logo {
    max-width: 200px;
    max-height: 60px;
    object-fit: contain;
    object-position: left;
  }

  .colors {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 12px;
  }

  .warning {
    font-size: 13px;
    color: color-mix(in srgb, var(--status-changes) var(--status-ink, 100%), var(--text));
  }

  .choice {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 20px;
    margin: 0;
    padding: 0;
    border: 0;
  }

  .choice legend {
    width: 100%;
    margin-bottom: 6px;
  }

  .choice__item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: var(--hit);
  }

  .media-box {
    display: flex;
    flex-direction: column;
    gap: 10px;
  }

  .thumb {
    width: 220px;
    aspect-ratio: 16 / 9;
    object-fit: cover;
    border-radius: var(--radius-md);
    border: 1px solid var(--border);
  }

  .file-button {
    cursor: pointer;
  }

  .file-button:focus-within {
    box-shadow: var(--focus-ring);
  }

  .links {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin: 0;
    padding: 0;
    border: 0;
  }

  .links__add {
    align-self: flex-start;
  }

  .link-row {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    align-items: center;
  }

  .link-row__url {
    flex: 1 1 120px;
    min-width: 0;
  }

  .link-row__label {
    flex: 0 1 140px;
  }

  .link-row__actions {
    display: flex;
    gap: 6px;
  }

  /* Phone: type and address, then the label, then the buttons on the right. */
  @media (max-width: 600px) {
    .link-row {
      padding-bottom: 12px;
      border-bottom: 1px solid var(--border);
    }

    .link-row__url {
      flex: 1 1 150px;
    }

    .link-row__label {
      flex: 1 1 100%;
    }

    .link-row__actions {
      flex: 1 1 100%;
      justify-content: flex-end;
    }

    .link-row__actions .btn {
      min-width: var(--hit);
      min-height: var(--hit);
    }
  }

  .progress {
    height: 6px;
    border-radius: 3px;
    background: var(--border);
    overflow: hidden;
  }

  .progress span {
    display: block;
    height: 100%;
    background: var(--accent);
  }

  .preview-panel {
    position: sticky;
    top: 20px;
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  .preview-head {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
  }

  .segmented {
    display: flex;
    gap: 4px;
  }

  .segmented [aria-pressed='true'] {
    border-color: var(--accent);
  }

  .preview {
    position: relative;
    height: 640px;
    overflow: auto;
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    font-size: 14px;
  }

  .preview--phone {
    width: 390px;
    max-width: 100%;
    height: 720px;
    margin: 0 auto;
    border-radius: 28px;
  }

  .preview__page {
    display: flex;
    flex-direction: column;
    min-height: 100%;
  }

  .preview__page > :global(.transfer-page) {
    flex: 1;
  }
</style>
