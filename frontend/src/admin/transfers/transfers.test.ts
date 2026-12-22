import { describe, expect, it } from 'vitest';
import { daysLeft, downloadsLabel, expiresIn } from './format';
import { defaultTitle, isJunk, merge, type PickedFile } from './pick';

const now = new Date('2026-12-22T10:00:00Z');
const picked = (path: string): PickedFile => ({ file: new File(['x'], path.split('/').pop()!), path });

describe('transfer deadlines', () => {
  it('counts whole days and words the last hours', () => {
    expect(expiresIn('2027-01-21T10:00:00Z', now)).toBe('expire dans 30 jours');
    expect(expiresIn('2026-12-23T12:00:00Z', now)).toBe('expire demain');
    expect(expiresIn('2026-12-22T15:30:00Z', now)).toBe('expire dans 5 h');
    expect(expiresIn('2026-12-22T10:30:00Z', now)).toBe('expire dans moins d’une heure');
    expect(expiresIn('2026-12-21T10:00:00Z', now)).toBe('expiré');
    expect(daysLeft('2026-12-24T09:00:00Z', now)).toBe(1);
  });

  it('words the downloads', () => {
    expect(downloadsLabel(0)).toBe('aucun téléchargement');
    expect(downloadsLabel(1)).toBe('1 téléchargement');
    expect(downloadsLabel(4)).toBe('4 téléchargements');
  });
});

describe('picked files', () => {
  it('names a folder sent whole after it, else the first file and the others', () => {
    expect(defaultTitle([picked('Rushes/A.mov'), picked('Rushes/Son/A.wav')])).toBe('Rushes');
    expect(defaultTitle([picked('A.mov'), picked('B.mov'), picked('C.mov')])).toBe('A.mov et 2 autres');
    expect(defaultTitle([picked('Dossier/A.mov'), picked('B.mov')])).toBe('A.mov et 1 autre');
    expect(defaultTitle([])).toBe('');
  });

  it('leaves out system files and keeps one file per path', () => {
    expect(isJunk('.DS_Store')).toBe(true);
    expect(isJunk('._A001.mov')).toBe(true);
    expect(isJunk('.env')).toBe(false);
    const merged = merge([picked('a.txt')], [picked('A.TXT'), picked('.DS_Store'), picked('b.txt')]);
    expect(merged.map((p) => p.path)).toEqual(['A.TXT', 'b.txt']);
  });
});
