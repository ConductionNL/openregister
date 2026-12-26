/*!
 * The table picker of a database source: it lists the tables and views of a
 * saved source and picks which ones become schemas of its virtual register.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { flushPromises, mount } from '@vue/test-utils'
import DatabaseTablePicker from './DatabaseTablePicker.vue'
import { authConfigOf, connectionOf } from './sourceForm.js'

jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/vue', () =>
	require('../../views/__mocks__/goldenDom.js').library(),
)

/**
 * @param {object} props Props.
 * @return {import('@vue/test-utils').VueWrapper} The picker.
 */
function mountPicker(props = {}) {
	return mount(DatabaseTablePicker, {
		props: { sourceId: 7, modelValue: [], ...props },
	})
}

/**
 * @param {boolean} ok Whether the answer is a success.
 * @param {object} body The JSON body.
 * @return {void}
 */
function answer(ok, body) {
	global.fetch = jest.fn().mockResolvedValue({ ok, json: async () => body })
}

describe('DatabaseTablePicker', () => {
	it('lists the tables, then the views, of the saved source', async () => {
		answer(true, {
			tables: ['applicants', 'permits'],
			views: ['active_permits'],
			chosen: [],
		})
		const wrapper = mountPicker()

		await wrapper.vm.load()
		await flushPromises()

		expect(global.fetch).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/sources/7/tables',
			expect.any(Object),
		)
		expect(wrapper.vm.names).toEqual([
			{ name: 'applicants', isView: false },
			{ name: 'permits', isView: false },
			{ name: 'active_permits', isView: true },
		])
		expect(wrapper.emitted('update:modelValue')).toBeUndefined()
	})

	it('takes over the pick the source already holds', async () => {
		answer(true, { tables: ['permits'], views: [], chosen: ['permits'] })
		const wrapper = mountPicker()

		await wrapper.vm.load()

		expect(wrapper.emitted('update:modelValue')[0][0]).toEqual(['permits'])
	})

	it('picks and drops a table', () => {
		const wrapper = mountPicker({ modelValue: ['permits'] })

		wrapper.vm.toggle('applicants', true)
		wrapper.vm.toggle('permits', false)

		expect(wrapper.emitted('update:modelValue')[0][0]).toEqual([
			'permits',
			'applicants',
		])
		expect(wrapper.emitted('update:modelValue')[1][0]).toEqual([])
	})

	it('says why when the tables cannot be read', async () => {
		answer(false, { error: 'Could not connect to the database source' })
		const wrapper = mountPicker()

		await wrapper.vm.load()

		expect(wrapper.vm.loaded).toBe(false)
		expect(wrapper.vm.error).toBe('Could not connect to the database source')
	})
})

describe('DatabaseTablePicker edge cases', () => {
	it('says the action failed when the request throws, and stops loading', async () => {
		global.fetch = jest.fn().mockRejectedValue(new Error('offline'))
		const wrapper = mountPicker()

		await wrapper.vm.load()

		expect(wrapper.vm.error).toBe('The action failed')
		expect(wrapper.vm.loading).toBe(false)
		expect(wrapper.vm.loaded).toBe(false)
	})

	it('uses a generic message for a refusal without an error', async () => {
		answer(false, {})
		const wrapper = mountPicker()

		await wrapper.vm.load()

		expect(wrapper.vm.error).toBe('The action failed')
	})

	it('treats missing lists as empty and keeps an existing pick', async () => {
		answer(true, { tables: 'x', chosen: ['permits'] })
		const wrapper = mountPicker({ modelValue: ['applicants'] })

		await wrapper.vm.load()

		expect(wrapper.vm.loaded).toBe(true)
		expect(wrapper.vm.names).toEqual([])
		expect(wrapper.emitted('update:modelValue')).toBeUndefined()
	})

	it('clears an earlier error on a new read', async () => {
		answer(true, { tables: ['permits'], views: [] })
		const wrapper = mountPicker()
		wrapper.vm.error = 'old'

		await wrapper.vm.load()

		expect(wrapper.vm.error).toBe('')
	})
})

describe('sourceForm tables', () => {
	it('round-trips the pick through the auth config', () => {
		const connection = connectionOf({
			driver: 'pdo_sqlite',
			path: '/tmp/p.sqlite',
			tables: ['permits'],
		})
		expect(connection.tables).toEqual(['permits'])
		expect(authConfigOf(connection, 'pdo_sqlite').tables).toEqual(['permits'])
		expect(connectionOf({}).tables).toEqual([])
	})
})
