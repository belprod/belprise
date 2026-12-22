/**
 * Background video of the download page (§5.18), prepared in the admin's
 * browser: H.264 in MP4, 1080p at most, no sound, about 3 Mbit/s, the moov
 * box first (faststart), 60 s at most; and its still image (first frame).
 */
import { ALL_FORMATS, BlobSource, BufferTarget, Conversion, Input, Mp4OutputFormat, Output, canEncodeVideo } from 'mediabunny';
import { UserError } from '../../lib/errors';
import type { MediaInfo } from './analyze';

export const MAX_BYTES = 500 * 1024 * 1024;
export const MAX_SECONDS = 60;
export const MAX_HEIGHT = 1080;
const BITRATE = 3_000_000;

/** Why this video cannot be a background, or null. */
export function refusal(info: MediaInfo, size: number): string | null {
  if (size > MAX_BYTES) return 'La vidéo de fond ne doit pas dépasser 500 Mo.';
  if (info.container === 'mxf' || !info.codec.startsWith('avc')) return 'La vidéo de fond doit être en H.264 (MP4 ou MOV).';
  if (Math.min(info.width, info.height) > MAX_HEIGHT) return 'La vidéo de fond ne doit pas dépasser 1080p.';
  if (info.durationSeconds > MAX_SECONDS + 0.5) return 'La vidéo de fond ne doit pas dépasser 60 secondes.';
  return null;
}

/** The version shown, ready to send. */
export async function encodeBackground(file: File, onProgress: (ratio: number) => void, signal?: AbortSignal): Promise<File> {
  const input = new Input({ formats: ALL_FORMATS, source: new BlobSource(file) });
  const track = await input.getPrimaryVideoTrack();
  if (!track) throw new UserError('Ce fichier ne contient aucune piste vidéo.');
  const height = Math.min(MAX_HEIGHT, track.displayHeight - (track.displayHeight % 2));
  const width = Math.round((track.displayWidth * height) / track.displayHeight / 2) * 2;
  if (!(await canEncodeVideo('avc', { width, height, bitrate: BITRATE }))) {
    throw new UserError('Ce navigateur ne sait pas encoder en H.264 : utilisez Chrome, Edge ou Safari à jour.');
  }
  const target = new BufferTarget();
  const output = new Output({ format: new Mp4OutputFormat({ fastStart: 'in-memory' }), target });
  const conversion = await Conversion.init({
    input,
    output,
    tracks: 'primary',
    trim: { start: 0, end: MAX_SECONDS },
    video: { height, codec: 'avc', bitrate: BITRATE, forceTranscode: true },
    audio: { discard: true },
  });
  if (!conversion.isValid) {
    throw new UserError('Cette vidéo ne peut pas être décodée dans ce navigateur.');
  }
  conversion.onProgress = (progress) => onProgress(progress);
  const abort = (): void => void conversion.cancel();
  signal?.addEventListener('abort', abort);
  try {
    await conversion.execute();
  } finally {
    signal?.removeEventListener('abort', abort);
  }
  if (!target.buffer) throw new UserError('La vidéo de fond est incomplète.');
  return new File([target.buffer], 'background.mp4', { type: 'video/mp4' });
}

/** A frame of the video as a JPEG (the first one by default). */
export async function captureStill(file: Blob, seconds = 0): Promise<Blob> {
  const url = URL.createObjectURL(file);
  const video = document.createElement('video');
  video.muted = true;
  video.playsInline = true;
  video.preload = 'auto';
  video.src = url;
  try {
    await new Promise<void>((resolve, reject) => {
      video.onloadeddata = () => resolve();
      video.onerror = () => reject(new UserError('Cette vidéo ne peut pas être lue dans ce navigateur.'));
    });
    await new Promise<void>((resolve) => {
      video.onseeked = () => resolve();
      video.currentTime = Math.min(seconds, Math.max(0, video.duration - 0.1)) || 0.001;
    });
    const scale = Math.min(1, MAX_HEIGHT / video.videoHeight);
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(video.videoWidth * scale);
    canvas.height = Math.round(video.videoHeight * scale);
    canvas.getContext('2d')!.drawImage(video, 0, 0, canvas.width, canvas.height);
    return await new Promise<Blob>((resolve, reject) =>
      canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new UserError('L’image fixe n’a pas pu être créée.'))), 'image/jpeg', 0.85),
    );
  } finally {
    URL.revokeObjectURL(url);
  }
}
