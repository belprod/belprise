/** Download page of the transfers (§5.18). */
import type { PageLinkType } from './types';

export const LINK_LABELS: Record<PageLinkType, string> = {
  website: 'Site internet',
  instagram: 'Instagram',
  linkedin: 'LinkedIn',
  facebook: 'Facebook',
  youtube: 'YouTube',
  vimeo: 'Vimeo',
  tiktok: 'TikTok',
  x: 'X',
  behance: 'Behance',
  other: 'Autre',
};

/**
 * The still image replaces the background video on telephones, with data
 * saving on, and when the visitor prefers reduced motion.
 */
export function stillOnly(
  matchMedia: (query: string) => { matches: boolean },
  nav: { connection?: { saveData?: boolean } } & object,
): boolean {
  return (
    matchMedia('(max-width: 700px)').matches ||
    matchMedia('(prefers-reduced-motion: reduce)').matches ||
    (nav as { connection?: { saveData?: boolean } }).connection?.saveData === true
  );
}

/** Text on the accent colour, for the admin's live preview: white or near black. */
export function onAccent(accent: string, contrast: (a: string, b: string) => number): string {
  return contrast('#ffffff', accent) >= contrast('#0a0a0b', accent) ? '#ffffff' : '#0a0a0b';
}
