/*!
 * The switch handler for the open view's presentation: an editor saves,
 * a reader changes the page only and can save it as a new view.
 *
 * @spec openspec/changes/archive/2026-12-05-saved-view-presentation-picker/tasks.md#2.3
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	mayEditView,
	newViewFrom,
	switchPresentation,
} from './presentationSwitch.js'

const calendar = { viewType: 'calendar', calendar: { dateField: 'ontvangstdatum' } }

describe('mayEditView', () => {
	it('reads the access the server resolved, then falls back to ownership', () => {
		expect(mayEditView({ '@self': { access: 'owner' } }, 'ann')).toBe(true)
		expect(mayEditView({ '@self': { access: 'write' } }, 'ann')).toBe(true)
		expect(
			mayEditView({ '@self': { access: 'read' }, owner: 'ann' }, 'ann'),
		).toBe(false)
		expect(mayEditView({ owner: 'ann' }, 'ann')).toBe(true)
		expect(mayEditView({ owner: 'bob' }, 'ann')).toBe(false)
		expect(mayEditView(null, 'ann')).toBe(false)
	})
})

describe('switchPresentation', () => {
	it('saves the switch on the view for an editor', async () => {
		const updateView = jest.fn().mockResolvedValue({})
		const view = {
			id: 7,
			name: 'Post',
			owner: 'ann',
			presentation: { viewType: 'table' },
		}

		const result = await switchPresentation({
			view,
			presentation: calendar,
			uid: 'ann',
			updateView,
		})

		expect(updateView).toHaveBeenCalledWith(7, {
			...view,
			presentation: calendar,
		})
		expect(result).toEqual({ saved: true, session: null })
	})

	it('changes only the page for a reader and stores nothing', async () => {
		const updateView = jest.fn()
		const view = {
			id: 7,
			owner: 'bob',
			isPublic: true,
			'@self': { access: 'read' },
		}

		const result = await switchPresentation({
			view,
			presentation: calendar,
			uid: 'ann',
			updateView,
		})

		expect(updateView).not.toHaveBeenCalled()
		expect(result).toEqual({ saved: false, session: calendar })
	})

	it('lets a save refusal reach the caller', async () => {
		const updateView = jest
			.fn()
			.mockRejectedValue(new Error('presentation.calendar.dateField: unknown'))
		await expect(
			switchPresentation({
				view: { id: 1, owner: 'ann' },
				presentation: calendar,
				uid: 'ann',
				updateView,
			}),
		).rejects.toThrow('dateField')
	})
})

describe('newViewFrom', () => {
	it('keeps the open search and the chosen presentation, private to the reader', () => {
		const view = {
			id: 7,
			owner: 'bob',
			isPublic: true,
			description: 'd',
			configuration: { registers: [1] },
		}
		expect(
			newViewFrom(view, { presentation: calendar, name: ' Mijn post ' }),
		).toEqual({
			name: 'Mijn post',
			description: 'd',
			isPublic: false,
			isDefault: false,
			configuration: { registers: [1] },
			presentation: calendar,
		})
	})
})
