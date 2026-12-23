import { api, ApiError } from '../../lib/api';

/**
 * Grouped action (3.3): one request per item, in order; the items that
 * failed are named in the message, the others are done.
 */
export async function runBulk<T extends { id: number }>(
  items: T[],
  call: (item: T) => Promise<unknown>,
  name: (item: T) => string,
): Promise<string> {
  const failed: string[] = [];
  for (const item of items) {
    try {
      await call(item);
    } catch (e) {
      failed.push(`${name(item)}${e instanceof ApiError ? ` (${e.message})` : ''}`);
    }
  }
  return failed.length === 0 ? '' : `Non traité : ${failed.join(', ')}.`;
}

export function patchEach<T extends { id: number }>(base: string, items: T[], body: Record<string, unknown>, name: (item: T) => string): Promise<string> {
  return runBulk(items, (item) => api('PATCH', `${base}/${item.id}`, body), name);
}
