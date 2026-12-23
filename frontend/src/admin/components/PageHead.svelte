<script lang="ts">
  import { onMount, type Snippet } from 'svelte';
  import { followLink, location } from '../../lib/router.svelte';

  let {
    eyebrow,
    title,
    back,
    crumbs,
    actions,
    below,
  }: {
    eyebrow: string;
    title: string;
    back?: { href: string; label: string };
    /** Breadcrumb (3.3): where the page sits, client → project → video */
    crumbs?: { href: string; label: string }[];
    actions?: Snippet;
    /** Under the title: tags, meta… */
    below?: Snippet;
  } = $props();

  let heading: HTMLHeadingElement;

  $effect(() => {
    document.title = `${title} — belprise`;
  });

  // After in-app navigation, move focus to the new page title (screen readers).
  onMount(() => {
    if (location.navigated) heading.focus();
  });
</script>

<header class="page-head">
  {#if crumbs && crumbs.length > 0}
    <nav class="page-head__crumbs" aria-label="Fil d’Ariane">
      {#each crumbs as crumb, i (crumb.href)}
        {#if i > 0}<span aria-hidden="true">/</span>{/if}
        <a href={crumb.href} onclick={followLink}>{crumb.label}</a>
      {/each}
    </nav>
  {:else if back}
    <a class="page-head__back" href={back.href} onclick={followLink}>← {back.label}</a>
  {/if}
  <div class="page-head__row">
    <div class="page-head__titles">
      <p class="eyebrow">// {eyebrow}</p>
      <h1 class="display page-head__title" tabindex="-1" bind:this={heading}>{title}</h1>
      {#if below}{@render below()}{/if}
    </div>
    {#if actions}
      <div class="page-head__actions">{@render actions()}</div>
    {/if}
  </div>
</header>
