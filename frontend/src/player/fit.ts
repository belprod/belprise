/**
 * The whole player (picture and controls) in the space the window leaves:
 * no scrolling to reach the controls (view link §5.2, client review §5.1).
 */
const SCREEN_RATIO = 16 / 9; // the player's screen is always 16:9 (letterboxed inside)
const PLAYER_GAP = 10; // gap between screen and controls in Player.svelte
const MIN_WIDTH = 280;

/** Player width for a stage; null until the stage is measured. */
export function fitPlayerWidth(stageWidth: number, stageHeight: number, controlsHeight: number): number | null {
  if (stageWidth === 0) return null;
  return Math.floor(Math.max(Math.min(stageWidth, MIN_WIDTH), Math.min(stageWidth, (stageHeight - controlsHeight) * SCREEN_RATIO)));
}

/** Follows the height of the player's controls (they wrap on narrow widths); returns the cleanup. */
export function observeControls(box: HTMLElement | null, onHeight: (height: number) => void): (() => void) | undefined {
  const controls = box?.querySelector<HTMLElement>('.controls');
  if (!controls) return undefined;
  const observer = new ResizeObserver(() => onHeight(controls.offsetHeight + PLAYER_GAP));
  observer.observe(controls);
  return () => observer.disconnect();
}
