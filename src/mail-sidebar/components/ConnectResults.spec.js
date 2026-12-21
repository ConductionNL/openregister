/**
 * ConnectResults lays the matches out as one listbox: options numbered across
 * the groups, the active one marked, picks and hovers reported by index, and a
 * loading or empty note only when it applies.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of a presentational result list.
 */
import { mount } from '@vue/test-utils'
import ConnectResults from './ConnectResults.vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		Object.entries(vars).reduce(
			(out, [key, value]) => out.replace(`{${key}}`, value),
			text,
		),
}))
jest.mock('./ObjectRow.vue', () => ({
	name: 'ObjectRow',
	props: ['kind', 'identifier', 'name', 'status', 'handler', 'term'],
	template: '<span class="row">{{ kind }}:{{ name }}</span>',
}))

const groups = [
	{
		schema: { id: 1 },
		title: 'Case',
		items: [
			{ id: 'a', name: 'Alpha', identifier: '1' },
			{ id: 'b', name: 'Beta', identifier: '2' },
		],
	},
	{
		schema: { id: 2 },
		title: 'Task',
		items: [{ id: 'c', name: 'Gamma', identifier: '3' }],
	},
]

function show (props = {}) {
  return mount(ConnectResults, { props: { groups, listId: 'list', ...props } })
}

describe('ConnectResults', () => {
	it('numbers the options across the groups under the list id', () => {
		const ids = show()
			.findAll('[role="option"]')
			.map((option) => option.attributes('id'))

		expect(ids).toEqual(['list-option-0', 'list-option-1', 'list-option-2'])
	})

	it('marks only the active option, by index across the groups', () => {
		const options = show({ activeIndex: 2 }).findAll('[role="option"]')

		expect(options.map((o) => o.attributes('aria-selected'))).toEqual([
			'false',
			'false',
			'true',
		])
		expect(options[2].classes()).toContain('or-connect-results__option--active')
		expect(options[0].classes()).not.toContain(
			'or-connect-results__option--active',
		)
	})

	it('marks nothing active for -1', () => {
		expect(show().findAll('.or-connect-results__option--active')).toHaveLength(0)
	})

	it('names each group and draws the kind on its rows', () => {
		const wrapper = show()

		expect(
			wrapper.findAll('[role="group"]').map((g) => g.attributes('aria-label')),
		).toEqual(['Case', 'Task'])
		expect(wrapper.findAll('.row').map((r) => r.text())).toEqual([
			'Case:Alpha',
			'Case:Beta',
			'Task:Gamma',
		])
	})

	it('emits the entry on click and the index across groups on hover', async () => {
		const wrapper = show()
		const options = wrapper.findAll('[role="option"]')

		await options[2].trigger('click')
		await options[1].trigger('mouseenter')

		expect(wrapper.emitted('pick')).toEqual([[groups[1].items[0]]])
		expect(wrapper.emitted('hover')).toEqual([[1]])
	})

	it('shows the loading note while searching, not the empty one', () => {
		const wrapper = show({ groups: [], loading: true, empty: true })

		expect(wrapper.find('.or-connect-results__note').text()).toBe('Loading…')
		expect(wrapper.find('[role="status"]').exists()).toBe(false)
	})

	it('names the term when a finished search found nothing', () => {
		const wrapper = show({ groups: [], empty: true, term: 'zzz' })

		expect(wrapper.find('[role="status"]').text()).toBe('Nothing matches “zzz”.')
	})

	it('shows no note for a list with matches', () => {
		expect(show().find('.or-connect-results__note').exists()).toBe(false)
	})
})
