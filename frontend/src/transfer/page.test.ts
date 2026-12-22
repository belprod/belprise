import { describe, expect, it } from 'vitest';
import { stillOnly } from './page';

const media = (matching: string[]) => (query: string) => ({ matches: matching.includes(query) });

describe('background video of the download page', () => {
  it('plays on a computer, and gives way to the still image otherwise', () => {
    expect(stillOnly(media([]), {})).toBe(false);
    expect(stillOnly(media(['(max-width: 700px)']), {})).toBe(true);
    expect(stillOnly(media(['(prefers-reduced-motion: reduce)']), {})).toBe(true);
    expect(stillOnly(media([]), { connection: { saveData: true } })).toBe(true);
  });
});
