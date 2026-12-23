<script lang="ts">
  import { saveViewMode, type ViewMode } from '../lists/viewMode';
  import Icon from './Icon.svelte';

  let { mode = $bindable(), list }: { mode: ViewMode; /** Name under which the choice is remembered */ list: string } = $props();

  function pick(next: ViewMode): void {
    mode = next;
    saveViewMode(list, next);
  }
</script>

<div class="view-toggle" role="group" aria-label="Affichage">
  <button class="view-toggle__btn" type="button" aria-pressed={mode === 'list'} title="Liste" onclick={() => pick('list')}>
    <Icon name="list" size={18} /><span class="visually-hidden">Liste</span>
  </button>
  <button class="view-toggle__btn" type="button" aria-pressed={mode === 'grid'} title="Vignettes" onclick={() => pick('grid')}>
    <Icon name="grid" size={18} /><span class="visually-hidden">Vignettes</span>
  </button>
</div>

<style>
  .view-toggle {
    display: inline-flex;
    gap: 2px;
    padding: 3px;
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-pill);
  }

  .view-toggle__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 36px;
    border: 0;
    border-radius: var(--radius-pill);
    background: transparent;
    color: var(--text-muted);
  }

  .view-toggle__btn[aria-pressed='true'] {
    background: var(--border-strong);
    color: var(--text);
  }
</style>
