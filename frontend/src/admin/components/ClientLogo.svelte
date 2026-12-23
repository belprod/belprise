<script lang="ts">
  import { analyzeLogo, LOGO_BACKGROUNDS, type LogoTone } from '../lists/logoTone';

  // A client's logo on the background that shows it best (3.3).
  let { url, name, size = 'md' }: { url: string | null; name: string; size?: 'sm' | 'md' | 'lg' | 'card' } = $props();

  let tone = $state<LogoTone | null>(null);
  $effect(() => {
    tone = null;
    if (url) void analyzeLogo(url).then((t) => (tone = t));
  });
  const background = $derived(tone === null || tone === 'own' ? 'transparent' : LOGO_BACKGROUNDS[tone]);
</script>

<span class={["logo", `logo--${size}`, { "logo--own": tone === "own" }]} style:background={url ? background : undefined}>
  {#if url}
    <img src={url} alt="" />
  {:else}
    <span class="logo__initial" aria-hidden="true">{name.trim().charAt(0).toLocaleUpperCase('fr')}</span>
  {/if}
</span>

<style>
  .logo {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: none;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    background: var(--surface-3);
  }

  .logo img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
  }

  .logo--own img {
    width: 100%;
    height: 100%;
    max-width: none;
    max-height: none;
    object-fit: cover;
  }

  .logo--sm {
    width: 64px;
    height: 40px;
    padding: 5px 7px;
  }

  .logo--md {
    width: 120px;
    height: 72px;
    padding: 10px 14px;
    border-radius: var(--radius-md);
  }

  .logo--lg {
    width: 160px;
    height: 96px;
    padding: 12px 18px;
    border-radius: var(--radius-md);
  }

  .logo--card {
    width: 100%;
    height: 150px;
    padding: 22px 28px;
    border: 0;
    border-bottom: 1px solid var(--border);
    border-radius: 0;
  }

  .logo--own {
    padding: 0;
  }

  .logo__initial {
    font-family: var(--font-display);
    font-size: 1.6em;
    color: var(--text-muted);
  }

  .logo--card .logo__initial {
    font-size: 48px;
  }
</style>
