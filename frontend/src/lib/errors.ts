/** An error whose message is written for the user (French), shown as is. */
export class UserError extends Error {
  constructor(message: string) {
    super(message);
    this.name = 'UserError';
  }
}

/** Errors built by belprise itself, with a message meant for the user. */
const SAFE = new Set(['ApiError', 'AnalysisError', 'PlaybackError', 'UserError']);

/** A JS chunk that no longer exists on the server (belprise was updated while the page was open). */
const STALE_CHUNK = /dynamically imported module|Importing a module script failed|error loading dynamically imported module/i;

/**
 * Message to show for any caught error: ours as they are, anything else
 * (browser, library) replaced by a French sentence, the detail kept in the console.
 */
export function userMessage(error: unknown, fallback: string): string {
  if (error instanceof Error && SAFE.has(error.name)) return error.message;
  console.error(error);
  if (error instanceof Error && STALE_CHUNK.test(error.message)) {
    return 'belprise a été mis à jour : rechargez la page, puis recommencez.';
  }
  return fallback;
}
