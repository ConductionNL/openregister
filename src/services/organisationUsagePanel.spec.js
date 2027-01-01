/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import {
	lifecycleActionLabel,
	lifecycleDoneMessage,
	lifecycleLine,
	usagePanelRows,
} from './organisationUsagePanel.js'

jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
jest.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
	translate: (app, text, vars) => text.replace(/\{(\w+)\}/g, (_, k) => vars?.[k] ?? ''),
}))

describe('organisation usage panel text', () => {
	it('writes one line per quota, measured or not', () => {
		const rows = usagePanelRows({ quota: { users: 10, objects: 100 }, usage: { users: 4 } })
		expect(rows).toEqual(expect.arrayContaining([
			{ kind: 'users', label: 'Members', text: '4 of 10' },
			{ kind: 'objects', label: 'Records', text: 'Not measured' },
		]))
		expect(rows).toHaveLength(2)
	})

	it('writes no lines without a quota', () => {
		expect(usagePanelRows({ quota: {}, usage: {} })).toEqual([])
		expect(usagePanelRows(null)).toEqual([])
	})

	it('says since when an organisation is suspended', () => {
		const line = lifecycleLine({ status: 'suspended', suspendedAt: '2026-03-05T10:00:00Z' }, 'en-GB')
		expect(line).toBe('Suspended since 5 Mar, API blocked')
	})

	it('says nothing for an active organisation or a missing date', () => {
		expect(lifecycleLine({ status: 'active' })).toBe('')
		expect(lifecycleLine({ status: 'retained' })).toBe('')
		expect(lifecycleLine(null)).toBe('')
	})

	it('labels the lifecycle actions and keeps an unknown one as it is', () => {
		expect(lifecycleActionLabel('activate')).toBe('Reactivate')
		expect(lifecycleActionLabel('deprovision')).toBe('Remove organisation')
		expect(lifecycleActionLabel('archive')).toBe('archive')
	})

	it('names the organisation in the done message', () => {
		expect(lifecycleDoneMessage({ action: 'suspend', name: 'Acme' })).toBe('Acme is suspended')
		expect(lifecycleDoneMessage({ action: 'archive', name: 'Acme' })).toBe('')
	})
})
