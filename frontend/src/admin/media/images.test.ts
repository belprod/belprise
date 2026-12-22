import { describe, expect, it } from 'vitest';
import { secondsToFrame } from '../../lib/timecode';
import { frameTime, spriteLayout } from './images';

describe('cover frame', () => {
  it('seeks into the middle of the chosen frame, which reads back as the same frame', () => {
    for (const rate of [{ num: 25, den: 1 }, { num: 24000, den: 1001 }, { num: 30000, den: 1001 }]) {
      for (const frame of [0, 1, 547, 107891]) {
        expect(secondsToFrame(frameTime(frame, rate), rate)).toBe(frame);
      }
    }
  });

  it('keeps one tile per second, 200 at most', () => {
    expect(spriteLayout(25)).toEqual({ count: 25, interval: 1 });
    expect(spriteLayout(3600).count).toBe(200);
  });
});
