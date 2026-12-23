import { can, type AdminSession } from './session';

/** Signed-in session, shared by the admin pages (role, organization). */
export const current = $state<{ session: AdminSession | null }>({ session: null });

/** A viewer: forms are shown disabled (the server refuses any change anyway). */
export function readOnly(): boolean {
  return current.session !== null && !can(current.session, 'edit');
}

/** Deleting a client, a project or a video: administrators only (§2.2). */
export function canDelete(): boolean {
  return current.session !== null && can(current.session, 'delete');
}
