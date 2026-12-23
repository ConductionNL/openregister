/*!
 * When releasing a lock is an administrator breaking it.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { breaksLock } from './lockBreak.js'

const ADMIN = { uid: 'admin', isAdmin: true }

describe('breaksLock', () => {
	it('never breaks without a lock or for someone who is not an administrator', () => {
		expect(breaksLock(null, ADMIN)).toBe(false)
		expect(breaksLock({ kind: 'run' }, null)).toBe(false)
		expect(breaksLock({ kind: 'run' }, { uid: 'u', isAdmin: false })).toBe(false)
		expect(breaksLock({ kind: 'run' }, { uid: 'u', isAdmin: 'yes' })).toBe(false)
	})

	it('breaks a flow run lock', () => {
		expect(breaksLock({ kind: 'run' }, ADMIN)).toBe(true)
	})

	it('breaks a user lock only when another user holds it', () => {
		expect(breaksLock({ user: 'alice' }, ADMIN)).toBe(true)
		expect(breaksLock({ user: 'admin' }, ADMIN)).toBe(false)
		expect(breaksLock({ user: '' }, ADMIN)).toBe(false)
		expect(breaksLock({ user: 42 }, ADMIN)).toBe(false)
	})
})
