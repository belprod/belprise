/**
 * Automatic quality (§5.7 bis): the player starts on the 720p playback
 * version and moves to the original (the master) when it is worth it and the
 * connection can carry it. No other quality is encoded.
 */

export type QualityMode = 'auto' | 'proxy' | 'original';

/** The master, as far as the player needs it; null when it cannot replace the 720p. */
export interface OriginalInfo {
  /** Average bit rate, in bits per second */
  bitRate: number;
  height: number;
  /** RFC 6381 codec string, e.g. "avc1.640028" */
  codec: string;
}

/** Proxy height: below this many displayed lines, the original shows nothing more. */
export const PROXY_HEIGHT = 720;
/** Seconds of the original fetched to measure the connection. */
export const PROBE_SECONDS = 2;
const PROBE_MIN_BYTES = 1024 * 1024;
const PROBE_MAX_BYTES = 8 * 1024 * 1024;
/** The connection must carry the original this many times faster than it plays. */
export const MARGIN = 1.5;
const CACHE_KEY = 'belprise.bandwidth';
const CACHE_MS = 10 * 60 * 1000;

/** Can the original be worth measuring at all here? */
export function originalWorthTrying(
  original: OriginalInfo | null,
  displayedLines: number,
  saveData: boolean,
  canPlay: (codec: string) => boolean,
): boolean {
  return (
    original !== null &&
    original.bitRate > 0 &&
    original.height > PROXY_HEIGHT &&
    displayedLines > PROXY_HEIGHT &&
    !saveData &&
    canPlay(original.codec)
  );
}

/** Bytes fetched for the measurement: two seconds of the original, within limits. */
export function probeBytes(bitRate: number): number {
  return Math.round(Math.min(PROBE_MAX_BYTES, Math.max(PROBE_MIN_BYTES, (bitRate / 8) * PROBE_SECONDS)));
}

/** Is the measured connection (bits per second) fast enough for the original? */
export function fastEnough(measured: number, bitRate: number): boolean {
  return measured >= bitRate * MARGIN;
}

/** Last measure of this tab, kept a few minutes (a new version does not measure again). */
export function cachedBandwidth(now = Date.now()): number | null {
  try {
    const saved = JSON.parse(sessionStorage.getItem(CACHE_KEY) ?? 'null') as { bps?: unknown; at?: unknown } | null;
    if (saved && typeof saved.bps === 'number' && typeof saved.at === 'number' && now - saved.at < CACHE_MS) {
      return saved.bps;
    }
  } catch {
    // storage unavailable or corrupt: measure again
  }
  return null;
}

export function rememberBandwidth(bps: number, now = Date.now()): void {
  try {
    sessionStorage.setItem(CACHE_KEY, JSON.stringify({ bps, at: now }));
  } catch {
    // storage unavailable
  }
}

/**
 * Throughput, in bits per second, of the first bytes of the original (Range
 * request). Timed from the response headers, so latency barely counts.
 * Gives up after the time the original would need with the margin: what
 * arrived by then gives a (too low) rate.
 */
export async function measureBandwidth(url: string, bitRate: number, signal?: AbortSignal): Promise<number> {
  const bytes = probeBytes(bitRate);
  // The time the original needs with the margin, plus one second for the first byte.
  const limitMs = ((bytes * 8) / (bitRate * MARGIN)) * 1000 + 1000;
  const controller = new AbortController();
  const abort = (): void => controller.abort();
  signal?.addEventListener('abort', abort);
  let received = 0;
  let startAt: number | null = null;
  let lastAt = 0;
  let timer: ReturnType<typeof setTimeout> | undefined;
  try {
    timer = setTimeout(abort, limitMs);
    const response = await fetch(url, {
      headers: { Range: `bytes=0-${bytes - 1}` },
      cache: 'no-store',
      credentials: 'same-origin',
      signal: controller.signal,
    });
    if (!response.ok || !response.body) return 0;
    startAt = performance.now();
    const reader = response.body.getReader();
    for (;;) {
      const { done, value } = await reader.read();
      if (done) break;
      received += value.byteLength;
      lastAt = performance.now();
      if (received >= bytes) {
        void reader.cancel();
        break;
      }
    }
  } catch {
    if (signal?.aborted) throw new DOMException('Aborted', 'AbortError');
    // timeout: rate of what arrived
  } finally {
    clearTimeout(timer);
    signal?.removeEventListener('abort', abort);
  }
  if (startAt === null || received === 0) return 0;
  const seconds = Math.max(lastAt - startAt, 1) / 1000;
  return (received * 8) / seconds;
}
