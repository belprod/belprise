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
