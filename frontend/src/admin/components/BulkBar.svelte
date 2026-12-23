<script lang="ts">
  import type { Snippet } from 'svelte';

  // Grouped actions on the checked rows (3.3).
  let { count, noun, onClear, children }: { count: number; /** [singular, plural] */ noun: [string, string]; onClear: () => void; children: Snippet } = $props();
</script>

{#if count > 0}
  <div class="bulk" role="region" aria-label="Actions groupées">
    <p class="bulk__count" role="status">{count} {count > 1 ? noun[1] : noun[0]}</p>
    <div class="bulk__actions">
      {@render children()}
      <button class="btn btn--small bulk__clear" type="button" onclick={onClear}>Tout décocher</button>
    </div>
  </div>
{/if}

<style>
  .bulk {
    position: sticky;
    top: 12px;
    z-index: 20;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 16px;
    padding: 8px 8px 8px 20px;
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-pill);
    background: var(--surface-3);
    box-shadow: 0 10px 28px rgb(0 0 0 / 0.4);
  }

  .bulk__count {
    flex: 1;
    font-weight: 500;
    font-size: 14px;
  }

  .bulk__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }

  .bulk__clear {
    border-color: transparent;
    color: var(--text-muted);
  }
</style>
