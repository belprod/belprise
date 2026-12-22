import { describe, expect, it, vi } from 'vitest';
import { ApiError } from './api';
import { UserError, userMessage } from './errors';

describe('userMessage', () => {
  it('keeps messages written for the user', () => {
    expect(userMessage(new ApiError('Quota atteint.', 413), 'x')).toBe('Quota atteint.');
    expect(userMessage(new UserError('Session expirée.'), 'x')).toBe('Session expirée.');
    const analysis = new Error('Ce MP4 n’a pas pu être lu.');
    analysis.name = 'AnalysisError';
    expect(userMessage(analysis, 'x')).toBe('Ce MP4 n’a pas pu être lu.');
  });

  it('replaces browser and library messages', () => {
    const log = vi.spyOn(console, 'error').mockImplementation(() => {});
    expect(userMessage(new TypeError('Failed to fetch dynamically imported module: /assets/analyze-x.js'), 'Analyse impossible.')).toMatch(/rechargez la page/);
    expect(userMessage(new Error('EncodingError: codec not supported'), 'Préparation impossible.')).toBe('Préparation impossible.');
    expect(userMessage('oops', 'Une erreur est survenue.')).toBe('Une erreur est survenue.');
    log.mockRestore();
  });
});
