/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MachineCredentials, exercised through its options object: the request body
 * carries the owner fields and a grant with only the parts the form names.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

import MachineCredentials from './MachineCredentials.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), delete: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: (url) => '/index.php' + url,
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	t: (_app, text) => text,
	translate: (_app, text) => text,
}))
jest.mock(
	'@nextcloud/vue',
	() =>
		new Proxy(
			{ __esModule: true },
			{
				get: (target, prop) =>
					prop in target
						? target[prop]
						: { name: String(prop), render: () => null },
			},
		),
)

/**
 * The payload for a form.
 *
 * @param {object} changes Fields that differ from a blank form.
 * @return {object} The body.
 */
function payloadFor(changes) {
	const form = { ...MachineCredentials.methods.emptyForm(), ...changes }
	return MachineCredentials.methods.payload.call({ form })
}

describe('MachineCredentials payload', () => {
	it('sends only the verbs when the form names no schemas and no expiry', () => {
		expect(
			payloadFor({
				name: 'Zaaksysteem',
				ownerGroup: 'ict',
				contactName: 'Jan',
				contactEmail: 'jan@example.org',
				purpose: 'Sync',
			}),
		).toEqual({
			name: 'Zaaksysteem',
			ownerGroup: 'ict',
			contactName: 'Jan',
			contactEmail: 'jan@example.org',
			purpose: 'Sync',
			grant: { verbs: ['read'] },
		})
	})

	it('trims the named schemas and drops empty ones', () => {
		expect(
			payloadFor({ schemas: ' a, ,b ', verbs: ['read', 'create'] }).grant,
		).toEqual({ verbs: ['read', 'create'], schemas: ['a', 'b'] })
	})

	it('expires at the end of the chosen day', () => {
		const grant = payloadFor({ expiresAt: '2027-01-31' }).grant
		expect(grant.expiresAt).toBe(new Date('2027-01-31T23:59:59').toISOString())
		expect(grant.schemas).toBeUndefined()
	})
})
