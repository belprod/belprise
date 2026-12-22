/**
 * Sending a transfer (§5.18): the files one after the other, in chunks, with
 * resume. It lives outside the pages, so the upload goes on while the admin
 * navigates; the link is shown once every file is there.
 */
import { api } from '../../lib/api';
import { userMessage } from '../../lib/errors';
import { ChunkSender } from '../chunks';
import { fingerprint } from '../media/fingerprint';
import { fileSource } from '../media/source';
import type { Transfer, TransferFile } from '../types';
import type { PickedFile } from './pick';

const SPEED_WINDOW_MS = 20_000;

export type TransferJobState = 'preparing' | 'uploading' | 'offline' | 'done' | 'error' | 'cancelled';

export interface TransferJob {
  key: number;
  transferId: number | null;
  title: string;
  /** Files still to send, matched with their row on the server */
  files: { picked: PickedFile; remote: TransferFile | null }[];
  size: number;
  /** Bytes confirmed for the whole transfer, plus the chunk in flight */
  sent: number;
  state: TransferJobState;
  message: string;
  speed: number;
  eta: number | null;
  /** Index of the file being sent */
  index: number;
  transfer: Transfer | null;
}

/** Fingerprint of a file under the path it has in the transfer. */
export function printOf(file: File, path: string): Promise<string> {
  return fingerprint({ ...fileSource(file), name: path });
}

class TransferUploads {
  jobs = $state<TransferJob[]>([]);
  /** Increments when a transfer goes online (lists reload). */
  completed = $state(0);

  #nextKey = 1;
  #sender = new ChunkSender();
  #running = false;

  get busy(): boolean {
    return this.jobs.some((job) => ['preparing', 'uploading', 'offline'].includes(job.state));
  }

  jobFor(transferId: number): TransferJob | null {
    return this.jobs.find((job) => job.transferId === transferId) ?? null;
  }

  /**
   * A new transfer: fingerprints, then the server creates it (quota checked
   * before the first byte), then the files are sent.
   */
  async create(
    files: PickedFile[],
    fields: { title: string; message: string; password: string },
    onPreparing: (done: number, total: number) => void,
  ): Promise<TransferJob> {
    const list: { path: string; size: number; fingerprint: string }[] = [];
    for (const [i, picked] of files.entries()) {
      onPreparing(i, files.length);
      list.push({ path: picked.path, size: picked.file.size, fingerprint: await printOf(picked.file, picked.path) });
    }
    onPreparing(files.length, files.length);
    const transfer = await api<Transfer>('POST', '/api/admin/transfers', {
      files: list,
      title: fields.title,
      message: fields.message,
      password: fields.password || null,
    });
    // The server cleans the names: match by position, which it keeps.
    return this.#queue(
      transfer,
      files.map((picked, i) => ({ picked, remote: transfer.files[i] ?? null })),
    );
  }

  /**
   * Resumes an interrupted upload with the files chosen again: each one is
   * matched with a file of the transfer by its size and fingerprint.
   * Returns the paths of the transfer still missing.
   */
  async resume(transfer: Transfer, files: PickedFile[]): Promise<{ job: TransferJob | null; missing: string[] }> {
    const pending = transfer.files.filter((f) => !f.complete);
    const matched: { picked: PickedFile; remote: TransferFile }[] = [];
    for (const remote of pending) {
      for (const picked of files.filter((p) => p.file.size === remote.size)) {
        if ((await printOf(picked.file, remote.path)) === remote.fingerprint) {
          matched.push({ picked, remote });
          break;
        }
      }
    }
    const missing = pending.filter((f) => !matched.some((m) => m.remote.id === f.id)).map((f) => f.path);
    if (missing.length > 0) return { job: null, missing };
    return { job: this.#queue(transfer, matched), missing: [] };
  }

  retry(job: TransferJob): void {
    job.state = 'preparing';
    job.message = 'En attente…';
    void this.#runQueue();
  }

  async cancel(job: TransferJob): Promise<void> {
    job.state = 'cancelled';
    job.message = 'Envoi interrompu. Il peut être repris depuis la liste des transferts pendant 24 heures.';
    this.#sender.abort();
  }

  dismiss(job: TransferJob): void {
    this.jobs = this.jobs.filter((j) => j.key !== job.key);
  }

  /** Read through a method: the state changes while awaiting. */
  #cancelled(job: TransferJob): boolean {
    return job.state === 'cancelled';
  }

  #queue(transfer: Transfer, files: { picked: PickedFile; remote: TransferFile | null }[]): TransferJob {
    const existing = this.jobFor(transfer.id);
    if (existing) this.dismiss(existing);
    const done = transfer.files.filter((f) => f.complete).reduce((sum, f) => sum + f.size, 0);
    this.jobs.push({
      key: this.#nextKey++,
      transferId: transfer.id,
      title: transfer.title,
      files,
      size: transfer.size,
      sent: done,
      state: 'preparing',
      message: 'En attente…',
      speed: 0,
      eta: null,
      index: 0,
      transfer,
    });
    void this.#runQueue();
    return this.jobs[this.jobs.length - 1]!;
  }

  async #runQueue(): Promise<void> {
    if (this.#running) return;
    this.#running = true;
    try {
      for (;;) {
        const job = this.jobs.find((j) => j.state === 'preparing');
        if (!job) break;
        await this.#run(job);
      }
    } finally {
      this.#running = false;
    }
  }

  async #run(job: TransferJob): Promise<void> {
    const samples: { time: number; bytes: number }[] = [];
    const record = (bytes: number): void => {
      const now = performance.now();
      job.sent = bytes;
      samples.push({ time: now, bytes });
      while (samples.length > 2 && now - samples[0]!.time > SPEED_WINDOW_MS) samples.shift();
      const first = samples[0]!;
      const elapsed = (now - first.time) / 1000;
      if (elapsed > 1) {
        job.speed = (bytes - first.bytes) / elapsed;
        job.eta = job.speed > 0 ? (job.size - bytes) / job.speed : null;
      }
    };
    try {
      job.state = 'uploading';
      // Where the server is for each file (another tab may have sent some).
      const fresh = await api<Transfer>('GET', `/api/admin/transfers/${job.transferId}`);
      const byId = new Map(fresh.files.map((f) => [f.id, f]));
      let before = fresh.files.filter((f) => f.complete).reduce((sum, f) => sum + f.size, 0);
      for (const [index, entry] of job.files.entries()) {
        const remote = entry.remote === null ? null : byId.get(entry.remote.id);
        if (!remote || remote.complete) continue;
        job.index = index;
        job.message = job.files.length > 1 ? `Envoi de ${remote.path} (${index + 1} / ${job.files.length})…` : 'Envoi en cours…';
        await this.#sender.send({
          file: entry.picked.file,
          received: remote.bytesReceived,
          url: (offset) => `/api/admin/transfers/${job.transferId}/files/${remote.id}?offset=${offset}`,
          status: async () => {
            const t = await api<Transfer>('GET', `/api/admin/transfers/${job.transferId}`);
            return t.files.find((f) => f.id === remote.id)?.bytesReceived ?? 0;
          },
          onProgress: (sent) => record(before + sent),
          onOffline: (offline) => {
            if (job.state === 'cancelled') return;
            job.state = offline ? 'offline' : 'uploading';
            if (offline) {
              job.message = 'Connexion perdue : reprise automatique dès son retour…';
              job.speed = 0;
              job.eta = null;
            }
          },
          cancelled: () => job.state === 'cancelled',
        });
        if (this.#cancelled(job)) return;
        before += remote.size;
      }
      job.message = 'Mise en ligne…';
      job.eta = null;
      job.transfer = await api<Transfer>('POST', `/api/admin/transfers/${job.transferId}/complete`);
      job.state = 'done';
      job.message = 'Transfert en ligne : copiez le lien et envoyez-le.';
      this.completed++;
    } catch (e) {
      if (job.state === 'cancelled') return;
      job.state = 'error';
      job.message = userMessage(e, 'L’envoi a été interrompu : vérifiez la connexion, puis reprenez-le.');
    }
  }
}

export const transferUploads = new TransferUploads();

// Leaving the page would stop the upload: ask first.
window.addEventListener('beforeunload', (event) => {
  if (transferUploads.busy) event.preventDefault();
});
