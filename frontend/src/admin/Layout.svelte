<script lang="ts">
  import { onMount } from 'svelte';
  import { api, ApiError } from '../lib/api';
  import { formatBytes, formatLongDate } from '../lib/format';
  import { followLink, location } from '../lib/router.svelte';
  import { unread } from './badge.svelte';
  import UploadCard from './components/UploadCard.svelte';
  import ClientPage from './pages/ClientPage.svelte';
  import SettingsPage from './pages/SettingsPage.svelte';
  import TeamPage from './pages/TeamPage.svelte';
  import ClientsList from './pages/ClientsList.svelte';
  import CollectionPage from './pages/CollectionPage.svelte';
  import CollectionsList from './pages/CollectionsList.svelte';
  import DashboardPage from './pages/DashboardPage.svelte';
  import RevisionsPage from './pages/RevisionsPage.svelte';
  import NotFound from './pages/NotFound.svelte';
  import ProjectPage from './pages/ProjectPage.svelte';
  import ProjectsList from './pages/ProjectsList.svelte';
  import DownloadPageSettings from './pages/DownloadPageSettings.svelte';
  import TransferPage from './pages/TransferPage.svelte';
  import TransfersList from './pages/TransfersList.svelte';
  import VideoPage from './pages/VideoPage.svelte';
  import VideosList from './pages/VideosList.svelte';
  import PageHead from './components/PageHead.svelte';
  import { ADMIN_BASE, SECTIONS, parseAdminRoute, settingsTabs, type AdminRoute } from './sections';
  import { untilReset } from './demo';
  import { can, logout, ROLE_LABELS, type AdminSession } from './session';

  let {
    session,
    onLogout,
    onSession,
  }: { session: AdminSession; onLogout: (session: AdminSession) => void; onSession: (session: AdminSession) => void } = $props();

  const route = $derived<AdminRoute>(parseAdminRoute(location.path) ?? { section: SECTIONS[0]!, view: 'index' });
  const section = $derived(route.section);

  // Équipe, Organisation, Page de téléchargement and Mon compte share one entry, « Réglages » (3.3).
  const tabs = $derived(settingsTabs(can(session, 'team')));
  const menu = $derived([
    ...SECTIONS.filter((item) => !item.settingsTab && (!item.adminOnly || can(session, 'team'))).map((item) => ({
      id: item.id as string,
      path: item.path,
      label: item.label,
      active: item.id === section.id,
    })),
    { id: 'settings-group', path: tabs[0]!.path, label: 'Réglages', active: section.settingsTab === true },
  ]);
  const routeKey = $derived(location.path + location.search);
  const pageId = $derived(route.view === 'detail' ? route.id : null);
  let busy = $state(false);

  // Public demo: the time left before the reset (§5.16).
  let now = $state(Date.now());
  onMount(() => {
    if (!session.demo) return;
    const timer = setInterval(() => (now = Date.now()), 30_000);
    return () => clearInterval(timer);
  });

  // Badge: refreshed every minute and on each page change (a review marks comments as read).
  onMount(() => {
    const timer = setInterval(() => void unread.refresh(), 60_000);
    return () => clearInterval(timer);
  });
  $effect(() => {
    void location.path;
    const timer = setTimeout(() => void unread.refresh(), 800);
    return () => clearTimeout(timer);
  });

  // Phone (under 900 px): the menu opens over the page (§5.7).
  let menuOpen = $state(false);
  let toggle = $state<HTMLButtonElement>();
  let panel = $state<HTMLElement>();

  function openMenu(): void {
    menuOpen = true;
    queueMicrotask(() => panel?.querySelector<HTMLElement>('a, button')?.focus());
  }

  function closeMenu(restoreFocus: boolean): void {
    if (!menuOpen) return;
    menuOpen = false;
    if (restoreFocus) toggle?.focus();
  }

  // A link chosen: the menu closes and the new page takes the focus (PageHead).
  $effect(() => {
    void location.path;
    menuOpen = false;
  });

  function onKeydown(event: KeyboardEvent): void {
    if (menuOpen && event.key === 'Escape') {
      event.preventDefault();
      closeMenu(true);
    }
  }

  // Encoding of the playback versions, chosen by each user when the operator allows the server (3.3).
  const showEncoding = $derived(session.encodingAllowed === true && can(session, 'edit') && !session.demo);
  let encodingBusy = $state(false);
  let encodingError = $state('');
  async function chooseEncoding(encoding: 'browser' | 'server'): Promise<void> {
    if (encodingBusy || session.encoding === encoding) return;
    encodingBusy = true;
    encodingError = '';
    try {
      onSession(await api<AdminSession>('PATCH', '/api/admin/account/encoding', { encoding }));
    } catch (e) {
      encodingError = e instanceof ApiError ? e.message : 'Une erreur est survenue.';
    } finally {
      encodingBusy = false;
    }
  }

  async function signOut(): Promise<void> {
    busy = true;
    try {
      onLogout(await logout());
    } catch {
      busy = false;
    }
  }
</script>

<svelte:window onkeydown={onKeydown} />

<div class="admin" data-role={session.user?.role}>
  <nav class={['nav', { 'nav--open': menuOpen }]} aria-label="Administration">
    <div class="nav__bar">
    {#if session.organization?.logoUrl}
      <a class="nav__brand" href={ADMIN_BASE} onclick={followLink}>
        <img src={session.organization.logoUrl} alt="{session.organization.name} — tableau de bord" />
      </a>
    {:else}
      <a class="wordmark nav__logo" href={ADMIN_BASE} onclick={followLink}>
        belprise<span class="wordmark__dot">.</span>
      </a>
    {/if}
    {#if !session.organization?.logoUrl}
      <!-- With a logo, the logo alone (its alt text names the organization). -->
      <p class="nav__org">{session.organization?.name}</p>
    {/if}
    {#if unread.count > 0}
      <a class="nav__unread" href="{ADMIN_BASE}/revisions" onclick={followLink}>
        <span class="nav__badge" aria-hidden="true">{unread.count}</span>
        <span class="visually-hidden">Révisions, {unread.count} non lu{unread.count > 1 ? 's' : ''}</span>
      </a>
    {/if}
    <button
      class="btn nav__toggle"
      type="button"
      aria-expanded={menuOpen}
      aria-controls="admin-menu"
      bind:this={toggle}
      onclick={() => (menuOpen ? closeMenu(true) : openMenu())}
    >
      <svg class="nav__toggle-icon" viewBox="0 0 20 20" aria-hidden="true">
        {#if menuOpen}
          <path d="M5 5l10 10M15 5L5 15" />
        {:else}
          <path d="M3 6h14M3 10h14M3 14h14" />
        {/if}
      </svg>
      {menuOpen ? 'Fermer' : 'Menu'}
    </button>
    </div>
    <div class="nav__panel" id="admin-menu" bind:this={panel}>
    <ul class="nav__menu">
      {#each menu as item (item.id)}
        <li>
          <a
            class="nav__link"
            href={item.path}
            aria-current={item.active ? (route.view === 'index' && item.path === section.path ? 'page' : 'true') : undefined}
            onclick={followLink}
          >
            {item.label}
            {#if item.id === 'revisions' && unread.count > 0}
              <span class="nav__badge" aria-hidden="true">{unread.count}</span><span class="visually-hidden">, {unread.count} non lu{unread.count > 1 ? 's' : ''}</span>
            {/if}
          </a>
        </li>
      {/each}
    </ul>
    <div class="nav__bottom">
      {#if !session.demo}<UploadCard />{/if}
      <div class="nav__account">
        <p class="nav__who">
          <span class="nav__user">{session.user?.name}</span>
          {#if session.user}<span class="nav__role">{ROLE_LABELS[session.user.role]}</span>{/if}
        </p>
        {#if showEncoding}
          <div class="encoding" role="radiogroup" aria-label="Encodage des versions de lecture">
            <span class="encoding__label" aria-hidden="true">Encodage</span>
            <span class="encoding__switch">
              {#each [['browser', 'Navigateur', 'Dans ce navigateur : gardez la page ouverte après l’envoi.'], ['server', 'Serveur', 'Sur le serveur, en arrière-plan : vous pouvez fermer la page après l’envoi.']] as [value, label, hint] (value)}
                <button
                  class="encoding__option"
                  type="button"
                  role="radio"
                  aria-checked={(session.encoding ?? 'browser') === value}
                  title={hint}
                  disabled={encodingBusy}
                  onclick={() => chooseEncoding(value as 'browser' | 'server')}>{label}</button
                >
              {/each}
            </span>
          </div>
          {#if encodingError}<p class="form-error" role="alert">{encodingError}</p>{/if}
        {/if}
        <button class="nav__logout" type="button" onclick={signOut} disabled={busy}>Se déconnecter</button>
      </div>
      <p class="nav__signature">
        <span class="wordmark">belprise<span class="wordmark__dot">.</span></span> · propulsé par
        <a href="https://belprod.fr" target="_blank" rel="noopener noreferrer">belprod</a>
      </p>
    </div>
    </div>
  </nav>
  {#if menuOpen}
    <!-- Touching beside the menu closes it (Escape for the keyboard). -->
    <div class="nav__backdrop" aria-hidden="true" onclick={() => closeMenu(true)}></div>
  {/if}

  <main class="main">
    <div class="main__inner">
    {#if session.demo}
      <p class="demo-banner" role="status">
        <strong>Démo — remise à zéro dans {untilReset(session.demo.resetAt, now)}.</strong>
        Essayez tout : révisions, statuts, liens, collections. Seul l’envoi de fichiers est désactivé.
        <span class="demo-banner__credit">{session.demo.credit}</span>
      </p>
    {/if}
    {#if session.lifecycle?.deletionAt}
      <p class="quota-banner quota-banner--full" role="status">
        <strong>Suppression de l’organisation programmée le {formatLongDate(session.lifecycle.deletionAt)}.</strong>
        Toutes les données seront effacées ce jour-là. D’ici là, récupérez vos masters (« Télécharger le master » sur chaque version) ;
        les liens partagés restent actifs, les nouveaux envois sont bloqués.
        {session.lifecycle.deletionBy === 'operator' ? 'Seul l’exploitant de belprise peut annuler cette demande.' : 'Un administrateur peut l’annuler dans Réglages › Organisation.'}
      </p>
    {:else if session.lifecycle?.purgeAt && session.storage}
      <p class="quota-banner quota-banner--full" role="status">
        <strong>Quota abaissé{session.lifecycle.downgradedFrom ? ` (${session.lifecycle.downgradedFrom} → ${session.storage.quotaLabel})` : ''} :
          libérez {formatBytes(Math.max(0, session.storage.used + session.storage.reserved - (session.storage.quota ?? 0)))} avant le {formatLongDate(session.lifecycle.purgeAt)}.</strong>
        Les nouveaux envois sont bloqués. À cette date, si le stockage dépasse encore {session.storage.quotaLabel}, des vidéos entières seront supprimées :
        d’abord les archivées, puis les autres, de la dernière activité la plus ancienne à la plus récente. Téléchargez les masters à garder.
      </p>
    {:else if session.storage && session.storage.ratio >= 0.8}
      <p class={["quota-banner", { 'quota-banner--full': session.storage.ratio >= 1 }]} role="status">
        {#if session.storage.ratio >= 1}
          Stockage plein (quota de {session.storage.quotaLabel}) : les nouveaux envois sont bloqués.
          Archivez ou supprimez des vidéos, ou demandez un quota plus grand à l’exploitant.
        {:else}
          Stockage utilisé à {Math.round(session.storage.ratio * 100)} % de votre quota ({session.storage.quotaLabel}).
        {/if}
      </p>
    {/if}
    {#key routeKey}
      {#if section.id === 'clients'}
        {#if route.view === 'index'}<ClientsList />{:else}<ClientPage id={pageId} />{/if}
      {:else if section.id === 'projects'}
        {#if route.view === 'index'}<ProjectsList />{:else}<ProjectPage id={pageId} />{/if}
      {:else if section.id === 'videos'}
        {#if route.view === 'index'}<VideosList />{:else}<VideoPage id={pageId} />{/if}
      {:else if section.id === 'collections'}
        {#if route.view === 'index'}<CollectionsList />{:else}<CollectionPage id={pageId} />{/if}
      {:else if section.id === 'transfers'}
        {#if route.view === 'index'}<TransfersList />{:else}<TransferPage id={pageId} />{/if}
      {:else if section.id === 'dashboard'}
        <DashboardPage />
      {:else if section.id === 'revisions'}
        <RevisionsPage />
      {:else if section.settingsTab && (!section.adminOnly || can(session, 'team'))}
        <PageHead eyebrow={session.organization?.name ?? 'Réglages'} title="Réglages" />
        {#if tabs.length > 1}
          <nav class="tabs" aria-label="Réglages">
            {#each tabs as tab (tab.id)}
              <a class="tabs__tab" href={tab.path} aria-current={tab.id === section.id ? 'page' : undefined} onclick={followLink}
                >{#if tab.shortLabel}<span class="tabs__long">{tab.label}</span><span class="tabs__short">{tab.shortLabel}</span>{:else}{tab.label}{/if}</a
              >
            {/each}
          </nav>
        {/if}
        {#if section.id === 'settings'}
          <SettingsPage {session} {onSession} />
        {:else if section.id === 'download-page'}
          <DownloadPageSettings />
        {:else if section.id === 'team'}
          <TeamPage part="team" />
        {:else if section.id === 'organization'}
          <TeamPage part="organization" />
        {/if}
      {:else}
        <NotFound />
      {/if}
    {/key}
    </div>
  </main>
</div>

<style>
  .tabs {
    display: flex;
    gap: 4px;
    overflow-x: auto;
    margin-top: -8px;
    border-bottom: 1px solid var(--border);
    scrollbar-width: none;
  }

  .tabs__tab {
    flex: none;
    padding: 10px 14px;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    color: var(--text-muted);
    font-size: 14px;
    text-decoration: none;
    white-space: nowrap;
  }

  .tabs__tab:hover {
    color: var(--text);
  }

  .tabs__short {
    display: none;
  }

  /* Phone: every tab in view, on two lines if needed (audit UI-002). */
  @media (max-width: 600px) {
    .tabs {
      flex-wrap: wrap;
      overflow-x: visible;
    }

    .tabs__tab {
      padding: 10px;
    }

    .tabs__long {
      display: none;
    }

    .tabs__short {
      display: inline;
    }
  }

  .tabs__tab[aria-current='page'] {
    border-bottom-color: var(--accent);
    color: var(--text);
    font-weight: 600;
  }

  .admin {
    display: flex;
    min-height: 100vh;
    background: var(--bg);
    color: var(--text);
  }

  /* Fixed-width menu that stays in view; the page scrolls beside it. */
  .nav {
    flex: 0 0 248px;
    position: sticky;
    top: 0;
    height: 100vh;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 28px;
    padding: 24px 16px;
    border-right: 1px solid var(--border);
    background: var(--surface-1);
  }

  .nav__logo {
    align-self: flex-start;
    padding: 0 10px;
    border-radius: var(--radius-sm);
    font-size: 24px;
    text-decoration: none;
  }

  .nav__brand {
    display: flex;
    align-items: center;
    align-self: stretch;
    height: 48px;
    padding: 0 10px;
    border-radius: var(--radius-sm);
  }

  .nav__brand img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    object-position: left center;
  }

  .nav__menu {
    display: flex;
    flex-direction: column;
    gap: 2px;
    margin: 0;
    padding: 0;
    list-style: none;
  }

  .nav__link {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: var(--hit);
    padding: 0 12px;
    border-radius: 8px;
    color: var(--text-muted);
    text-decoration: none;
    transition: background-color 120ms ease, color 120ms ease;
  }

  .nav__badge {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 22px;
    margin-left: auto;
    padding: 0 6px;
    border-radius: var(--radius-pill);
    background: var(--accent);
    color: var(--on-accent);
    font-size: 11.5px;
    font-weight: 600;
  }

  .nav__link:hover {
    color: var(--text);
  }

  .nav__link[aria-current] {
    background: var(--surface-3);
    color: var(--text);
    font-weight: 500;
  }

  .nav__bottom {
    margin-top: auto;
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  .nav__account {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 14px 12px 0;
    border-top: 1px solid var(--border);
  }

  .nav__who {
    display: flex;
    flex-direction: column;
    gap: 2px;
  }

  .encoding {
    display: flex;
    flex-direction: column;
    gap: 6px;
  }

  .encoding__label {
    font-family: var(--font-mono);
    font-size: 11px;
    color: var(--text-muted);
  }

  .encoding__switch {
    display: flex;
    padding: 3px;
    border: 1px solid var(--border);
    border-radius: var(--radius-pill);
    background: var(--surface-2);
  }

  .encoding__option {
    flex: 1;
    min-height: 30px;
    padding: 0 10px;
    border: 0;
    border-radius: var(--radius-pill);
    background: transparent;
    color: var(--text-muted);
    font-size: 12.5px;
    cursor: pointer;
  }

  .encoding__option[aria-checked='true'] {
    background: var(--surface-3);
    color: var(--text);
    font-weight: 600;
  }

  .nav__user {
    font-weight: 500;
    overflow-wrap: anywhere;
  }

  .nav__role {
    color: var(--text-muted);
    font-size: 12px;
  }

  .nav__org {
    margin-top: -18px;
    color: var(--text-muted);
    font-size: 13px;
    overflow-wrap: anywhere;
  }

  .nav__signature {
    color: var(--text-muted);
    font-size: 11.5px;
  }

  .nav__signature .wordmark {
    font-size: 12px;
  }

  .nav__signature a {
    color: var(--text-soft);
  }

  .nav__logout {
    align-self: flex-start;
    min-height: 32px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--text-muted);
    font-size: 13px;
    text-decoration: underline;
    text-underline-offset: 3px;
    cursor: pointer;
  }

  .nav__logout:hover {
    color: var(--text);
  }

  .quota-banner {
    margin-bottom: 20px;
    padding: 12px 16px;
    border: 1px solid color-mix(in srgb, var(--status-changes) 45%, transparent);
    border-radius: var(--radius-md);
    background: color-mix(in srgb, var(--status-changes) 10%, transparent);
    font-size: 13.5px;
  }

  .demo-banner {
    margin-bottom: 20px;
    padding: 12px 16px;
    border: 1px solid color-mix(in srgb, var(--accent) 45%, transparent);
    border-radius: var(--radius-md);
    background: color-mix(in srgb, var(--accent) 10%, transparent);
    font-size: 13.5px;
    line-height: 1.5;
  }

  .demo-banner__credit {
    display: block;
    margin-top: 4px;
    color: var(--text-muted);
    font-size: 12px;
  }

  .quota-banner--full {
    border-color: color-mix(in srgb, var(--status-refused) 55%, transparent);
    background: color-mix(in srgb, var(--status-refused) 12%, transparent);
  }

  .main {
    flex: 1 1 auto;
    min-width: 0;
    padding: 32px clamp(20px, 3vw, 48px) 48px;
  }

  /* Readable line length on very wide screens (4K): content centred. */
  .main__inner {
    display: flex;
    flex-direction: column;
    gap: 28px;
    max-width: 1440px;
    margin: 0 auto;
  }

  /* Computer: the bar and the panel are only wrappers; nothing changes. */
  .nav__bar,
  .nav__panel {
    display: contents;
  }

  .nav__unread,
  .nav__toggle,
  .nav__backdrop {
    display: none;
  }

  /* Phone and tablet in portrait: a bar (logo, unread badge, "Menu"); the menu opens over the page. */
  @media (max-width: 900px) {
    .admin {
      flex-direction: column;
      flex-wrap: nowrap;
    }

    .nav {
      flex: none;
      position: sticky;
      z-index: 30;
      height: auto;
      overflow: visible;
      gap: 0;
      padding: 0;
      border-right: none;
      border-bottom: 1px solid var(--border);
    }

    .nav__bar {
      display: flex;
      align-items: center;
      gap: 12px;
      min-height: 60px;
      padding: 8px 12px 8px 16px;
    }

    .nav__logo {
      align-self: center;
      padding: 0;
      font-size: 22px;
    }

    .nav__brand {
      align-self: center;
      height: 40px;
      min-width: 0;
      padding: 0;
    }

    .nav__org {
      display: none;
    }

    .nav__unread {
      display: flex;
      align-items: center;
      justify-content: center;
      min-width: var(--hit);
      min-height: var(--hit);
      margin-left: auto;
      border-radius: var(--radius-pill);
    }

    .nav__unread .nav__badge {
      margin: 0;
    }

    .nav__unread {
      text-decoration: none;
    }

    .nav--open .nav__unread {
      visibility: hidden;
    }

    .nav__account {
      flex-direction: row;
      flex-wrap: wrap;
      align-items: center;
      gap: 4px 12px;
    }

    .nav__who {
      flex: 1 1 auto;
    }

    .encoding {
      flex: 1 1 100%;
    }

    .nav__user {
      flex: 1 1 auto;
    }

    .nav__logout {
      margin-top: 0;
    }

    .nav__toggle {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      min-height: var(--hit);
      margin-left: auto;
    }

    .nav__unread + .nav__toggle {
      margin-left: 0;
    }

    .nav__toggle-icon {
      width: 18px;
      height: 18px;
      fill: none;
      stroke: currentColor;
      stroke-width: 1.8;
      stroke-linecap: round;
    }

    .nav__panel {
      display: none;
    }

    .nav--open .nav__panel {
      position: absolute;
      top: 100%;
      left: 0;
      right: 0;
      display: flex;
      flex-direction: column;
      gap: 20px;
      max-height: calc(100dvh - 61px);
      overflow-y: auto;
      overscroll-behavior: contain;
      padding: 12px 16px 20px;
      border-bottom: 1px solid var(--border);
      background: var(--surface-1);
      box-shadow: 0 16px 32px rgb(0 0 0 / 0.35);
    }

    .nav__backdrop {
      display: block;
      position: fixed;
      inset: 0;
      z-index: 20;
      background: rgb(0 0 0 / 0.5);
    }

    .nav__bottom {
      margin: 0;
    }

    .nav__signature {
      display: none;
    }

    .main {
      flex: 1;
      padding: 20px 16px 40px;
    }
  }

  @media (prefers-reduced-motion: no-preference) and (max-width: 900px) {
    .nav--open .nav__panel {
      animation: nav-open 140ms ease-out;
    }

    @keyframes nav-open {
      from {
        opacity: 0;
        transform: translateY(-6px);
      }
    }
  }
</style>
