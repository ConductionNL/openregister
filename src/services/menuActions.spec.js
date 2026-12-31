/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	deleteAction,
	editAction,
	refreshAction,
	viewAction,
} from './menuActions.js'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('vue-material-design-icons/Eye.vue', () => ({ name: 'Eye' }))
jest.mock('vue-material-design-icons/Pencil.vue', () => ({ name: 'Pencil' }))
jest.mock('vue-material-design-icons/Refresh.vue', () => ({ name: 'Refresh' }))
jest.mock('vue-material-design-icons/TrashCanOutline.vue', () => ({
	name: 'TrashCanOutline',
}))

describe('menuActions', () => {
	const run = () => {}

	it.each([
		[viewAction, 'View', 'Eye'],
		[editAction, 'Edit', 'Pencil'],
		[deleteAction, 'Delete', 'TrashCanOutline'],
		[refreshAction, 'Refresh', 'Refresh'],
	])(
		'%p is labelled and iconed and runs the given handler',
		(make, label, icon) => {
			const action = make(run)
			expect(action.label).toBe(label)
			expect(action.icon.name).toBe(icon)
			expect(action.run).toBe(run)
		},
	)

	it.each([viewAction, editAction, deleteAction])(
		'%p takes extra state such as disabled',
		(make) => {
			expect(make(run, { disabled: true, title: 'Locked' })).toMatchObject({
				disabled: true,
				title: 'Locked',
			})
		},
	)

	it('a refresh action takes no extra state', () => {
		expect(Object.keys(refreshAction(run, { disabled: true }))).toEqual([
			'label',
			'icon',
			'run',
		])
	})
})
