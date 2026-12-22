import { describe, expect, it } from 'vitest';
import { fastEnough, originalWorthTrying, probeBytes, type OriginalInfo } from './quality';

const ORIGINAL: OriginalInfo = { bitRate: 20_000_000, height: 1080, codec: 'avc1.640028' };
const yes = (): boolean => true;

describe('automatic quality', () => {
  it('tries the original only when it shows more than the 720p', () => {
    expect(originalWorthTrying(ORIGINAL, 1080, false, yes)).toBe(true);
    expect(originalWorthTrying(null, 1080, false, yes)).toBe(false);
    expect(originalWorthTrying({ ...ORIGINAL, height: 720 }, 1080, false, yes)).toBe(false);
    // Player shown on fewer lines than the 720p already has (phone).
    expect(originalWorthTrying(ORIGINAL, 650, false, yes)).toBe(false);
    expect(originalWorthTrying(ORIGINAL, 720, false, yes)).toBe(false);
    expect(originalWorthTrying(ORIGINAL, 778, false, yes)).toBe(true);
  });

  it('never on data saving, an unknown bit rate or a codec the browser cannot play', () => {
    expect(originalWorthTrying(ORIGINAL, 1080, true, yes)).toBe(false);
    expect(originalWorthTrying({ ...ORIGINAL, bitRate: 0 }, 1080, false, yes)).toBe(false);
    expect(originalWorthTrying({ ...ORIGINAL, codec: 'hvc1.1.6.L120.90' }, 1080, false, (c) => c.startsWith('avc1'))).toBe(false);
  });

  it('fetches two seconds of the original, between 1 and 8 MB', () => {
    expect(probeBytes(20_000_000)).toBe(5_000_000);
    expect(probeBytes(1_000_000)).toBe(1024 * 1024);
    expect(probeBytes(400_000_000)).toBe(8 * 1024 * 1024);
  });

  it('needs the connection 1.5 times faster than the original', () => {
    expect(fastEnough(30_000_000, 20_000_000)).toBe(true);
    expect(fastEnough(29_999_999, 20_000_000)).toBe(false);
    expect(fastEnough(0, 20_000_000)).toBe(false);
  });
});
