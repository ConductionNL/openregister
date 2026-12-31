/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

import {
	integrationInclude,
	linkedTypeShown,
	schemaLinkedTypes,
} from './linkedTypeTabs.js'

describe('linkedTypeTabs', () => {
	it('reads no restriction from a schema without linkedTypes', () => {
		expect(schemaLinkedTypes(null)).toBeNull()
		expect(schemaLinkedTypes({ configuration: {} })).toBeNull()
		expect(schemaLinkedTypes({ configuration: { linkedTypes: [] } })).toBeNull()
	})

	it('maps the legacy ids to the registry ids', () => {
		expect(
			schemaLinkedTypes({
				configuration: { linkedTypes: ['mail', 'todos', 'calendar'] },
			}),
		).toEqual(['email', 'tasks', 'calendar'])
	})

	it('hides a governed integration the schema does not list', () => {
		const types = ['files', 'notes']
		expect(linkedTypeShown('calendar', types)).toBe(false)
		expect(linkedTypeShown('files', types)).toBe(true)
	})

	it('never hides an integration linkedTypes does not govern', () => {
		expect(linkedTypeShown('activity', ['files'])).toBe(true)
	})

	it('shows everything without a restriction', () => {
		expect(linkedTypeShown('calendar', null)).toBe(true)
		expect(integrationInclude([{ id: 'calendar' }], null)).toBeNull()
	})

	it('narrows the widget to the listed and the ungoverned integrations', () => {
		const providers = [
			{ id: 'calendar' },
			{ id: 'deck' },
			{ id: 'activity' },
			{ id: 'notes' },
		]
		expect(integrationInclude(providers, ['notes'])).toEqual([
			'activity',
			'notes',
		])
		expect(integrationInclude(providers, ['calendar', 'notes'])).toEqual([
			'calendar',
			'activity',
			'notes',
		])
	})
})
