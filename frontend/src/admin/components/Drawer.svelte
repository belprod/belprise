<script lang="ts">
  import type { Snippet } from 'svelte';
  import Icon from './Icon.svelte';

  // Side panel over the page (3.3): the settings of a client, a collection…
  let { open = $bindable(false), title, children }: { open?: boolean; title: string; children: Snippet } = $props();

  const uid = $props.id();
  let dialog: HTMLDialogElement;

  $effect(() => {
    if (open && !dialog.open) dialog.showModal();
    else if (!open && dialog.open) dialog.close();
  });
</script>

<dialog
  class="drawer"
  bind:this={dialog}
  aria-labelledby="{uid}-title"
  onclose={() => (open = false)}
  onclick={(e) => {
    // A click on the shade beside the panel closes it.
    if (e.target === dialog) open = false;
  }}
>
  <div class="drawer__panel">
    <div class="drawer__head">
      <h2 class="drawer__title" id="{uid}-title">{title}</h2>
      <button class="btn btn--icon" type="button" aria-label="Fermer" onclick={() => (open = false)}><Icon name="close" /></button>
    </div>
    {#if open}{@render children()}{/if}
  </div>
</dialog>

<style>
  .drawer {
    width: min(520px, 100vw);
    max-width: 100vw;
    height: 100dvh;
    max-height: 100dvh;
    margin: 0 0 0 auto;
    padding: 0;
    border: 0;
    border-left: 1px solid var(--border-strong);
    background: var(--surface-1);
    color: var(--text);
  }

  .drawer::backdrop {
    background: rgb(0 0 0 / 0.55);
  }

  .drawer__panel {
    display: flex;
    flex-direction: column;
    gap: 22px;
    min-height: 100%;
    padding: 24px 28px 32px;
  }

  .drawer__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
  }

  .drawer__title {
    font-size: 20px;
    font-weight: 600;
  }
</style>
