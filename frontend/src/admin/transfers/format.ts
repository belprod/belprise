/** Wording of the transfers (§5.18). */
import type { TransferState } from '../types';

export const STATE_LABELS: Record<TransferState, string> = {
  uploading: 'En cours d’envoi',
  active: 'Actif',
  disabled: 'Désactivé',
  expired: 'Expiré',
  deleted: 'Supprimé',
};

export const STATE_PILLS: Record<TransferState, string> = {
  uploading: 'pill--warn',
  active: 'pill--ok',
  disabled: 'pill--off',
  expired: 'pill--off',
  deleted: 'pill--off',
};

/** Alert colour under 3 days. */
export const SOON_DAYS = 3;

/** Whole days left before the deadline (0 on the last day). */
export function daysLeft(expiresAt: string, now: Date = new Date()): number {
  return Math.max(0, Math.floor((new Date(expiresAt).getTime() - now.getTime()) / 86_400_000));
}

/** "expire dans 12 jours", "expire demain", "expire aujourd’hui", "expiré". */
export function expiresIn(expiresAt: string, now: Date = new Date()): string {
  const ms = new Date(expiresAt).getTime() - now.getTime();
  if (ms <= 0) return 'expiré';
  const hours = ms / 3_600_000;
  if (hours < 24) return hours < 1 ? 'expire dans moins d’une heure' : `expire dans ${Math.floor(hours)} h`;
  const days = daysLeft(expiresAt, now);
  return days === 1 ? 'expire demain' : `expire dans ${days} jours`;
}

/** "1 téléchargement", "aucun téléchargement". */
export function downloadsLabel(count: number): string {
  if (count === 0) return 'aucun téléchargement';
  return `${count} téléchargement${count > 1 ? 's' : ''}`;
}
