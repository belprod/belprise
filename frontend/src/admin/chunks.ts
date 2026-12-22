/**
 * Sends one file in 32 MiB chunks, in order, each with its SHA-256 (same
 * protocol as the masters, §5.7): after a network cut it waits, asks the
 * server how much it has, and resumes from there.
 */
import { ApiError, getCsrfToken, notifyUnauthorized } from '../lib/api';
import { UserError } from '../lib/errors';
import { sha256Hex } from '../lib/sha256';

export const CHUNK_SIZE = 32 * 1024 * 1024;
const MAX_CORRUPT_RETRIES = 3;

export interface ChunkTarget {
  file: Blob;
  /** Bytes the server already has */
  received: number;
  /** PUT address of a chunk at this offset */
  url: (offset: number) => string;
  /** Asks the server how many bytes it has (after a cut) */
  status: () => Promise<number>;
  /** Bytes confirmed plus the chunk in flight */
  onProgress: (sent: number) => void;
  /** Connection lost (true) or back (false) */
  onOffline: (offline: boolean) => void;
  cancelled: () => boolean;
}

class NetworkError extends Error {}

export class ChunkSender {
  #xhr: XMLHttpRequest | null = null;

  abort(): void {
    this.#xhr?.abort();
  }

  /** Resolves when the server has the whole file (or when cancelled). */
  async send(target: ChunkTarget): Promise<void> {
    const size = target.file.size;
    let confirmed = target.received;
    let corrupt = 0;
    let backoff = 1000;
    target.onProgress(confirmed);

    while (confirmed < size) {
      if (target.cancelled()) return;
      const end = Math.min(size, confirmed + CHUNK_SIZE);
      const chunk = await target.file.slice(confirmed, end).arrayBuffer();
      const hash = await sha256Hex(chunk);
      const offset = confirmed;

      let result: { status: number; data: Record<string, unknown> | null };
      try {
        result = await this.#put(target.url(offset), chunk, hash, (loaded) => target.onProgress(offset + loaded));
      } catch (e) {
        if (target.cancelled() || !(e instanceof NetworkError)) throw e;
        confirmed = await this.#waitForServer(target, backoff);
        backoff = Math.min(backoff * 2, 30_000);
        target.onProgress(confirmed);
        continue;
      }

      const serverReceived = typeof result.data?.bytesReceived === 'number' ? result.data.bytesReceived : null;
      if (result.status === 200 && serverReceived !== null) {
        confirmed = serverReceived;
        corrupt = 0;
        backoff = 1000;
      } else if (result.status === 422 && ++corrupt <= MAX_CORRUPT_RETRIES) {
        // Damaged on the way (or the whole file did not match): send again from where the server is.
        if (serverReceived !== null) confirmed = serverReceived;
      } else if ((result.status === 409 || result.status === 400) && serverReceived !== null && serverReceived !== offset) {
        confirmed = serverReceived;
      } else if (result.status === 401) {
        notifyUnauthorized();
        throw new UserError('Session expirée : reconnectez-vous, puis reprenez l’envoi.');
      } else if (result.status === 507) {
        throw new UserError(typeof result.data?.error === 'string' ? result.data.error : 'Espace disque insuffisant.');
      } else if (result.status >= 500 || result.status === 0) {
        confirmed = await this.#waitForServer(target, backoff);
        backoff = Math.min(backoff * 2, 30_000);
      } else {
        throw new UserError(typeof result.data?.error === 'string' ? result.data.error : `Erreur ${result.status} pendant l’envoi.`);
      }
      target.onProgress(confirmed);
    }
  }

  async #waitForServer(target: ChunkTarget, delay: number): Promise<number> {
    target.onOffline(true);
    for (;;) {
      await new Promise<void>((resolve) => {
        const done = (): void => {
          clearTimeout(timer);
          window.removeEventListener('online', done);
          resolve();
        };
        const timer = setTimeout(done, delay);
        window.addEventListener('online', done);
      });
      if (target.cancelled()) return target.received;
      try {
        const received = await target.status();
        target.onOffline(false);
        return received;
      } catch (e) {
        if (e instanceof ApiError && e.status !== 0 && e.status < 500) throw e;
        delay = Math.min(delay * 2, 30_000);
      }
    }
  }

  #put(
    url: string,
    body: ArrayBuffer,
    hash: string,
    onProgress: (loaded: number) => void,
  ): Promise<{ status: number; data: Record<string, unknown> | null }> {
    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();
      this.#xhr = xhr;
      xhr.open('PUT', url);
      xhr.setRequestHeader('Content-Type', 'application/octet-stream');
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.setRequestHeader('X-CSRF-Token', getCsrfToken());
      xhr.setRequestHeader('X-Chunk-Sha256', hash);
      xhr.timeout = 15 * 60 * 1000;
      xhr.upload.onprogress = (event) => onProgress(event.loaded);
      xhr.onload = () => {
        let data: Record<string, unknown> | null = null;
        try {
          data = JSON.parse(xhr.responseText) as Record<string, unknown>;
        } catch {
          data = null;
        }
        resolve({ status: xhr.status, data });
      };
      xhr.onerror = () => reject(new NetworkError('network'));
      xhr.ontimeout = () => reject(new NetworkError('timeout'));
      xhr.onabort = () => reject(new NetworkError('aborted'));
      xhr.send(body);
    });
  }
}
