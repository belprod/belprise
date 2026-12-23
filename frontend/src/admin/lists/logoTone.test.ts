import { describe, expect, it } from 'vitest';
import { logoTone } from './logoTone';

function image(pixels: [number, number, number, number][], repeat = 1): Uint8ClampedArray {
  return new Uint8ClampedArray(Array.from({ length: repeat }, () => pixels.flat()).flat());
}

describe('client logo background', () => {
  it('puts a dark logo on white and a light one on #18181B', () => {
    const transparent: [number, number, number, number] = [0, 0, 0, 0];
    expect(logoTone(image([[79, 122, 42, 255], transparent], 50))).toBe('light'); // green wordmark
    expect(logoTone(image([[17, 17, 17, 255], transparent], 50))).toBe('light');
    expect(logoTone(image([[255, 255, 255, 255], transparent], 50))).toBe('dark');
    expect(logoTone(image([[240, 138, 75, 255], transparent], 50))).toBe('dark'); // orange: more contrast on dark
  });

  it('keeps the own background of a logo without transparency', () => {
    expect(logoTone(image([[122, 31, 43, 255]], 100))).toBe('own');
  });

  it('copes with an empty logo', () => {
    expect(logoTone(image([[0, 0, 0, 0]], 10))).toBe('dark');
  });
});
