/**
 * Background of a client's logo in the lists (3.3): white or #18181B,
 * whichever contrasts most with the logo's visible pixels; a logo without
 * transparency keeps its own background.
 */
export type LogoTone = 'light' | 'dark' | 'own';

export const LOGO_BACKGROUNDS = { light: '#ffffff', dark: '#18181b' } as const;
const DARK_LUMINANCE = 0.0103; // #18181b

function channel(value: number): number {
  const c = value / 255;
  return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
}

/** RGBA pixels (canvas ImageData) → the background to put behind them. */
export function logoTone(pixels: Uint8ClampedArray): LogoTone {
  let total = 0;
  let seeThrough = 0;
  let weight = 0;
  let luminance = 0;
  for (let i = 0; i + 3 < pixels.length; i += 4) {
    total++;
    const alpha = pixels[i + 3]! / 255;
    if (alpha < 0.98) seeThrough++;
    if (alpha < 0.5) continue;
    const l = 0.2126 * channel(pixels[i]!) + 0.7152 * channel(pixels[i + 1]!) + 0.0722 * channel(pixels[i + 2]!);
    luminance += l * alpha;
    weight += alpha;
  }
  if (total > 0 && seeThrough / total < 0.02) return 'own';
  if (weight === 0) return 'dark';
  const mean = luminance / weight;
  const onWhite = 1.05 / (mean + 0.05);
  const onDark = (mean + 0.05) / (DARK_LUMINANCE + 0.05);
  return onWhite >= onDark ? 'light' : 'dark';
}

const cache = new Map<string, Promise<LogoTone>>();

/** Reads the logo in the browser (same origin, signed URL); remembered for the page. */
export function analyzeLogo(url: string): Promise<LogoTone> {
  const key = url.split('?')[0]!;
  let tone = cache.get(key);
  if (!tone) {
    tone = new Promise<LogoTone>((resolve) => {
      const image = new Image();
      image.decoding = 'async';
      image.onload = () => {
        try {
          const size = 48;
          const canvas = document.createElement('canvas');
          canvas.width = size;
          canvas.height = size;
          const context = canvas.getContext('2d', { willReadFrequently: true })!;
          const ratio = Math.min(size / (image.naturalWidth || size), size / (image.naturalHeight || size));
          const w = Math.max(1, Math.round((image.naturalWidth || size) * ratio));
          const h = Math.max(1, Math.round((image.naturalHeight || size) * ratio));
          context.drawImage(image, 0, 0, w, h);
          resolve(logoTone(context.getImageData(0, 0, w, h).data));
        } catch {
          resolve('dark');
        }
      };
      image.onerror = () => resolve('dark');
      image.src = url;
    });
    cache.set(key, tone);
  }
  return tone;
}
