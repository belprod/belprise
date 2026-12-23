<script lang="ts" module>
  export interface MenuAction {
    label: string;
    /** Either an action or a file to download */
    onSelect?: () => void;
    href?: string;
    /** Help shown on hover */
    hint?: string;
    danger?: boolean;
    disabled?: boolean;
  }
</script>

<script lang="ts">
  import Icon, { type IconName } from './Icon.svelte';

  // "⋯" menu: the rare or destructive actions of a page or a row (3.3).
  // With text, the button shows it instead of "⋯" (e.g. « Exporter les marqueurs »).
  let {
    label,
    items,
    small = false,
    text,
    icon,
  }: { label: string; items: MenuAction[]; small?: boolean; text?: string; icon?: IconName } = $props();

  const uid = $props.id();
  let open = $state(false);
  let root = $state<HTMLDivElement>();
  let button = $state<HTMLButtonElement>();

  function entries(): HTMLElement[] {
    return [...(root?.querySelectorAll<HTMLElement>('[role="menuitem"]:not(:disabled)') ?? [])];
  }

  function show(focusLast = false): void {
    open = true;
    queueMicrotask(() => {
      const list = entries();
      (focusLast ? list.at(-1) : list[0])?.focus();
    });
  }

  function hide(restore: boolean): void {
    open = false;
    if (restore) button?.focus();
  }

  function choose(item: MenuAction): void {
    hide(true);
    item.onSelect?.();
  }

  function onMenuKey(event: KeyboardEvent): void {
    const list = entries();
    const index = list.indexOf(document.activeElement as HTMLElement);
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      const step = event.key === 'ArrowDown' ? 1 : -1;
      list[(index + step + list.length) % list.length]?.focus();
    } else if (event.key === 'Home' || event.key === 'End') {
      event.preventDefault();
      (event.key === 'Home' ? list[0] : list.at(-1))?.focus();
    } else if (event.key === 'Escape') {
      event.preventDefault();
      hide(true);
    } else if (event.key === 'Tab') {
      hide(false);
    }
  }

  function onButtonKey(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      show(event.key === 'ArrowUp');
    }
  }
</script>

<svelte:window
  onpointerdown={(e) => {
    if (open && root && !root.contains(e.target as Node)) hide(false);
  }}
/>

<div class="menu" bind:this={root}>
  <button
    class={['btn', { 'btn--icon': !text, 'btn--small': small }]}
    type="button"
    aria-label={text ? undefined : label}
    title={text ? undefined : label}
    aria-haspopup="menu"
    aria-expanded={open}
    aria-controls="{uid}-menu"
    bind:this={button}
    onclick={() => (open ? hide(false) : show())}
    onkeydown={onButtonKey}
  >
    {#if text}
      {#if icon}<Icon name={icon} />{/if}{text}<Icon name="chevron" />
    {:else}
      <Icon name="more" size={18} />
    {/if}
  </button>
  {#if open}
    <!-- svelte-ignore a11y_interactive_supports_focus -->
    <ul class="menu__list" id="{uid}-menu" role="menu" aria-label={label} onkeydown={onMenuKey}>
      {#each items as item (item.label)}
        <li role="none">
          {#if item.href}
            <a class="menu__item" role="menuitem" href={item.href} title={item.hint} download onclick={() => choose(item)}>{item.label}</a>
          {:else}
            <button
              class={['menu__item', { 'menu__item--danger': item.danger }]}
              type="button"
              role="menuitem"
              title={item.hint}
              disabled={item.disabled}
              onclick={() => choose(item)}
            >
              {item.label}
            </button>
          {/if}
        </li>
      {/each}
    </ul>
  {/if}
</div>

<style>
  .menu {
    position: relative;
    display: inline-flex;
  }

  .menu__list {
    position: absolute;
    top: calc(100% + 6px);
    right: 0;
    z-index: 30;
    min-width: 220px;
    margin: 0;
    padding: 6px;
    list-style: none;
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-md);
    background: var(--surface-2);
    box-shadow: 0 12px 32px rgb(0 0 0 / 0.45);
  }

  .menu__item {
    display: flex;
    align-items: center;
    width: 100%;
    min-height: 40px;
    padding: 0 12px;
    border: 0;
    border-radius: var(--radius-sm);
    background: transparent;
    color: var(--text);
    font-size: 14px;
    text-align: left;
    text-decoration: none;
    white-space: nowrap;
  }

  .menu__item:hover,
  .menu__item:focus-visible {
    background: var(--surface-3);
  }

  .menu__item:disabled {
    opacity: 0.5;
  }

  .menu__item--danger {
    color: var(--status-refused);
  }
</style>
