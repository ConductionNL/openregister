/**
 * Whether releasing this lock is an administrator breaking someone else's lock.
 *
 * A flow run's lock is never the viewer's own, and a user lock is another
 * holder's when it names a different user. Only an administrator breaks; for
 * everyone else the plain unlock route answers (and refuses where it must).
 *
 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-an-administrator-may-break-a-lock-and-the-break-is-recorded
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 *
 * @param {object|null} lock The record's lock (`@self.locked`), or null
 * @param {object|null} user The signed-in user (`getCurrentUser()`), or null
 * @return {boolean} True when the release must go through the break route
 */
export function breaksLock(lock, user) {
	if (!lock || !user || user.isAdmin !== true) {
		return false
	}

	if (lock.kind === 'run') {
		return true
	}

	return typeof lock.user === 'string' && lock.user !== '' && lock.user !== user.uid
}
