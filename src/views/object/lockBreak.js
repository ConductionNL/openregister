/*!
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

/**
 *
 * @param lock
 * @param user
 */
export function breaksLock(lock, user) {
	if (!lock || !isAdministrator(user)) {
		return false
	}
	return lock.kind === 'run' || heldByAnother(lock, user)
}

/**
 * Whether the signed-in user is an administrator.
 *
 * @param {object|null} user The signed-in user, or null
 * @return {boolean} True for an administrator
 */
function isAdministrator(user) {
	return Boolean(user) && user.isAdmin === true
}

/**
 * Whether a user lock names a holder other than the signed-in user.
 *
 * @param {object} lock The record's lock
 * @param {object} user The signed-in user
 * @return {boolean} True when someone else holds it
 */
function heldByAnother(lock, user) {
	return (
		typeof lock.user === 'string' && lock.user !== '' && lock.user !== user.uid
	)
}
