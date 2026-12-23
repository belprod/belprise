<script lang="ts">
  import { api, ApiError } from '../../lib/api';
  import { formatDay } from '../../lib/format';
  import type { LinkInfo } from '../types';
  import ConfirmDialog from './ConfirmDialog.svelte';
  import Icon from './Icon.svelte';

  let {
    link = $bindable(),
    title,
    description,
    expiry = true,
  }: { link: LinkInfo; title: string; description: string; /** false: the link has no date of its own (transfers) */ expiry?: boolean } = $props();

  const uid = $props.id();
  const STATUS = {
    active: { label: 'Actif', className: 'pill--ok' },
    disabled: { label: 'Désactivé', className: 'pill--off' },
    expired: { label: 'Expiré', className: 'pill--warn' },
  } as const;

  const url = $derived(window.location.origin + link.path);
  let busy = $state(false);
  let error = $state('');
  let copied = $state(false);
  let editingPassword = $state(false);
  let password = $state('');
  let confirmRegenerate = $state(false);
  let settingsOpen = $state(false);
  let urlInput: HTMLInputElement;
  let copiedTimer: ReturnType<typeof setTimeout> | undefined;

  async function patch(changes: Record<string, unknown>): Promise<boolean> {
    busy = true;
    error = '';
    try {
      link = await api<LinkInfo>('PATCH', `/api/admin/links/${link.id}`, changes);
      return true;
    } catch (e) {
      error = e instanceof ApiError ? e.message : 'Une erreur est survenue.';
      return false;
    } finally {
      busy = false;
    }
  }

  async function copy(): Promise<void> {
    try {
      await navigator.clipboard.writeText(url);
      copied = true;
      clearTimeout(copiedTimer);
      copiedTimer = setTimeout(() => (copied = false), 2000);
    } catch {
      // Clipboard unavailable (e.g. plain HTTP on another host): select the text instead.
      urlInput.select();
    }
  }

  async function savePassword(event: SubmitEvent): Promise<void> {
    event.preventDefault();
    if (await patch({ password })) {
      editingPassword = false;
      password = '';
    }
  }

  async function regenerate(): Promise<void> {
    link = await api<LinkInfo>('POST', `/api/admin/links/${link.id}/regenerate`);
  }
</script>

<!-- A link as one compact row (3.3); its settings unfold below. -->
<section class="link" aria-labelledby="{uid}-title">
  <div class="link__row">
    <div class="link__name">
      <h2 class="link__title" id="{uid}-title">
        <span class={['dot', { 'dot--on': link.status === 'active' }]} aria-hidden="true"></span>
        {title}
        {#if link.status !== 'active'}<span class="pill {STATUS[link.status].className}">{STATUS[link.status].label}</span>{/if}
        {#if link.hasPassword}<span class="link__lock" title="Protégé par un mot de passe"><Icon name="lock" /><span class="visually-hidden">Protégé par un mot de passe</span></span>{/if}
      </h2>
      <p class="link__description">{description}</p>
    </div>
    <div class="link__url">
      <label class="visually-hidden" for="{uid}-url">Adresse du lien</label>
      <input
        class="input input--mono link__input"
        id="{uid}-url"
        readonly
        value={url}
        bind:this={urlInput}
        onfocus={(e) => e.currentTarget.select()}
      />
      <button class="btn btn--small btn--primary" type="button" onclick={copy}><Icon name="copy" />{copied ? 'Copié' : 'Copier'}</button>
      <a class="btn btn--small btn--icon" href={url} target="_blank" rel="noopener noreferrer" aria-label="Ouvrir le lien" title="Ouvrir"><Icon name="open" /></a>
      <button
        class={['btn btn--small btn--icon can-edit', { 'btn--on': settingsOpen }]}
        type="button"
        aria-expanded={settingsOpen}
        aria-controls="{uid}-settings"
        aria-label="Réglages du lien"
        title="Réglages du lien"
        onclick={() => (settingsOpen = !settingsOpen)}><Icon name="sliders" /></button
      >
    </div>
  </div>
  <p class="visually-hidden" role="status">{copied ? 'Lien copié dans le presse-papiers.' : ''}</p>

  {#if settingsOpen}
    <div class="link__settings can-edit" id="{uid}-settings">
      <button
        class="switch"
        type="button"
        role="switch"
        aria-checked={link.isActive}
        disabled={busy}
        onclick={() => patch({ isActive: !link.isActive })}
      >
        <span class="switch__track" aria-hidden="true"></span>
        Lien actif
      </button>

      <div class="link-option">
        <span class="link-option__label">Mot de passe</span>
        {#if editingPassword}
          <form class="link-option__form" onsubmit={savePassword}>
            <label class="visually-hidden" for="{uid}-password">Nouveau mot de passe</label>
            <input
              class="input"
              id="{uid}-password"
              type="text"
              autocomplete="off"
              spellcheck="false"
              placeholder="Au moins 4 caractères"
              bind:value={password}
            />
            <button class="btn btn--small btn--primary" type="submit" disabled={busy}>Enregistrer</button>
            <button class="btn btn--small" type="button" onclick={() => (editingPassword = false)}>Annuler</button>
          </form>
        {:else}
          <span class="link-option__value">{link.hasPassword ? 'Protégé' : 'Aucun'}</span>
          <button class="btn btn--small" type="button" disabled={busy} onclick={() => (editingPassword = true)}>
            {link.hasPassword ? 'Changer' : 'Définir'}
          </button>
          {#if link.hasPassword}
            <button class="btn btn--small" type="button" disabled={busy} onclick={() => patch({ password: null })}>Retirer</button>
          {/if}
        {/if}
      </div>

      {#if expiry}
        <div class="link-option">
          <label class="link-option__label" for="{uid}-expiry">Expiration</label>
          <input
            class="input link-option__date"
            id="{uid}-expiry"
            type="date"
            value={link.expiresOn ?? ''}
            disabled={busy}
            onchange={(e) => patch({ expiresOn: e.currentTarget.value || null })}
          />
          {#if link.expiresOn}
            <button class="btn btn--small" type="button" disabled={busy} onclick={() => patch({ expiresOn: null })}>Sans limite</button>
          {/if}
        </div>
      {/if}

      <div class="link-option">
        <span class="link-option__label">Adresse</span>
        <button class="btn btn--small" type="button" onclick={() => (confirmRegenerate = true)}>Régénérer le lien…</button>
      </div>
    </div>
  {/if}
  {#if expiry && link.expiresOn}
    <p class="link__note">Le lien fonctionne jusqu’au {formatDay(link.expiresOn)} inclus.</p>
  {/if}
  {#if error}
    <p class="form-error" role="alert">{error}</p>
  {/if}
</section>

<ConfirmDialog bind:open={confirmRegenerate} title="Régénérer le lien ?" confirmLabel="Régénérer" danger onConfirm={regenerate}>
  <p>Une nouvelle adresse sera créée. L’ancienne cessera de fonctionner immédiatement : il faudra envoyer la nouvelle à vos interlocuteurs.</p>
</ConfirmDialog>

<style>
  .link {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 14px 16px;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: var(--surface-1);
  }

  .link__row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 20px;
  }

  .link__name {
    flex: 1 1 240px;
    min-width: 0;
  }

  .link__title {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 14px;
    font-weight: 600;
  }

  .link__lock {
    display: inline-flex;
    color: var(--text-muted);
  }

  .link__description {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: var(--text-muted);
  }

  .link__url {
    display: flex;
    align-items: center;
    gap: 6px;
    flex: 2 1 420px;
    min-width: 0;
  }

  .link__input {
    flex: 1;
    min-width: 0;
    height: 36px;
    font-size: 12.5px;
  }

  .link__settings {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding-top: 10px;
    border-top: 1px solid var(--border);
  }

  .link__note {
    margin: 0;
    font-size: 12.5px;
    color: var(--text-muted);
  }

  .link-option {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 12px;
    min-height: var(--hit);
  }

  .link-option__label {
    width: 110px;
    font-size: 13px;
    color: var(--text-muted);
  }

  .link-option__value {
    font-size: 13px;
    min-width: 60px;
  }

  .link-option__form {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    flex: 1;
  }

  .link-option__form .input {
    flex: 1 1 180px;
  }

  .link-option__date {
    width: auto;
    color-scheme: dark;
  }

  @media (max-width: 640px) {
    .link__url {
      flex-basis: 100%;
    }
  }
</style>
