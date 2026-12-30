/*!
 * The schema migrations tab: a field or record-type rename is previewed before it
 * runs, the run list shows what ran, and a finished run rolls back.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#3.1
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { flushPromises, mount } from '@vue/test-utils'
import SchemaMigrationsTab from './SchemaMigrationsTab.vue'
import {
	affectedCount,
	fetchSchemaRuns,
	previewSchemaMigration,
	renamePlan,
	rollbackSchemaRun,
	runSchemaMigration,
} from '../../services/schemaMigrations.js'

jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (match, key) =>
			key in vars ? String(vars[key]) : match,
		),
}))
jest.mock('@nextcloud/vue', () => {
	const { h } = require('vue')
	const slot = (name) => ({
		name,
		render() {
			return h('div', {}, this.$slots.default?.())
		},
	})
	const input = (name) => ({
		name,
		props: ['modelValue', 'label', 'inputLabel', 'disabled', 'options'],
		emits: ['update:modelValue'],
		render() {
			return h('input', {
				value: this.modelValue,
				disabled: this.disabled,
				onInput: (e) => this.$emit('update:modelValue', e.target.value),
			})
		},
	})
	return {
		__esModule: true,
		NcAppContentDetails: slot('NcAppContentDetails'),
		NcLoadingIcon: { name: 'NcLoadingIcon', render: () => h('x-loading') },
		NcButton: {
			name: 'NcButton',
			props: ['disabled', 'type'],
			emits: ['click'],
			render() {
				return h(
					'button',
					{
						disabled: this.disabled,
						type: this.type || 'button',
						onClick: () => this.$emit('click'),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'value'],
			emits: ['update:modelValue'],
			render() {
				return h(
					'label',
					{ onClick: () => this.$emit('update:modelValue', this.value) },
					this.$slots.default?.(),
				)
			},
		},
		NcSelect: input('NcSelect'),
		NcTextField: input('NcTextField'),
	}
})
jest.mock('../../services/schemaMigrations.js', () => {
	const actual = jest.requireActual('../../services/schemaMigrations.js')
	return {
		__esModule: true,
		...actual,
		fetchSchemaRuns: jest.fn(),
		previewSchemaMigration: jest.fn(),
		runSchemaMigration: jest.fn(),
		rollbackSchemaRun: jest.fn(),
	}
})

const SCHEMA = {
	id: 12,
	slug: 'melding',
	properties: { straat: { type: 'string' }, huisnummer: { type: 'integer' } },
}

/**
 * Mount the tab and let its read settle.
 *
 * @return {Promise<object>} The wrapper
 */
async function mountTab() {
	const wrapper = mount(SchemaMigrationsTab, { props: { schema: SCHEMA } })
	await flushPromises()
	return wrapper
}

/**
 * Fill the from and to fields.
 *
 * @param {object} wrapper The wrapper
 * @param {string} from The current name
 * @param {string} to The new name
 * @return {Promise<void>}
 */
async function fill(wrapper, from, to) {
	const inputs = wrapper.findAll('.renameFields input')
	if (from !== null) {
		await inputs[0].setValue(from)
	}
	await inputs[1].setValue(to)
}

beforeEach(() => {
	jest.clearAllMocks()
	fetchSchemaRuns.mockResolvedValue([])
})

describe('SchemaMigrationsTab', () => {
	it('previews a field rename, then runs exactly the previewed plan', async () => {
		previewSchemaMigration.mockResolvedValue({
			results: [
				{
					uuid: 'a',
					before: { straat: 'Dorpsstraat' },
					after: { straatnaam: 'Dorpsstraat' },
					changed: true,
				},
				{ uuid: 'b', before: {}, after: {}, changed: false },
			],
			warnings: [
				{
					kind: 'view',
					id: 4,
					name: 'Open meldingen',
					paths: ['query.straat'],
				},
			],
		})
		runSchemaMigration.mockResolvedValue({ id: 9 })
		const wrapper = await mountTab()

		expect(
			wrapper.find('[data-test="rename-run"]').attributes('disabled'),
		).toBeDefined()
		await fill(wrapper, 'straat', 'straatnaam')
		await wrapper.find('form').trigger('submit')
		await flushPromises()

		expect(previewSchemaMigration).toHaveBeenCalledWith(12, [
			{ op: 'rename', from: 'straat', to: 'straatnaam' },
		])
		expect(wrapper.find('.previewCount').text()).toBe(
			'1 of 2 sampled objects change',
		)
		expect(wrapper.find('.previewWarnings').text()).toContain(
			'Open meldingen (view): query.straat',
		)

		await wrapper.find('[data-test="rename-run"]').trigger('click')
		await flushPromises()
		expect(runSchemaMigration).toHaveBeenCalledWith(12, [
			{ op: 'rename', from: 'straat', to: 'straatnaam' },
		])
		expect(fetchSchemaRuns).toHaveBeenCalledTimes(2)
		expect(wrapper.find('.started').exists()).toBe(true)
	})

	it('renames the record type from its current slug and tells the parent', async () => {
		previewSchemaMigration.mockResolvedValue({
			results: [
				{
					op: 'renameSchema',
					from: 'melding',
					to: 'incident',
					objects: 14880,
					schemas: [],
				},
			],
			warnings: [],
		})
		runSchemaMigration.mockResolvedValue({ id: 10 })
		const wrapper = await mountTab()

		await wrapper.find('[data-test="rename-kind-schema"]').trigger('click')
		await fill(wrapper, null, 'incident')
		await wrapper.find('form').trigger('submit')
		await flushPromises()

		expect(previewSchemaMigration).toHaveBeenCalledWith(12, [
			{ op: 'renameSchema', from: 'melding', to: 'incident' },
		])
		expect(wrapper.find('.previewCount').text()).toBe(
			'Objects that change: 14880',
		)

		await wrapper.find('[data-test="rename-run"]').trigger('click')
		await flushPromises()
		expect(wrapper.emitted('renamed')).toEqual([['incident']])
	})

	it('does not preview a rename to the same name, and changing the form asks for a new preview', async () => {
		previewSchemaMigration.mockResolvedValue({ results: [], warnings: [] })
		const wrapper = await mountTab()

		await fill(wrapper, 'straat', 'straat')
		expect(
			wrapper.find('[data-test="rename-preview"]').attributes('disabled'),
		).toBeDefined()

		await fill(wrapper, 'straat', 'straatnaam')
		await wrapper.find('form').trigger('submit')
		await flushPromises()
		expect(
			wrapper.find('[data-test="rename-run"]').attributes('disabled'),
		).toBeUndefined()

		await fill(wrapper, 'straat', 'weg')
		expect(
			wrapper.find('[data-test="rename-run"]').attributes('disabled'),
		).toBeDefined()
	})

	it('shows the problems the server refused the plan with', async () => {
		previewSchemaMigration.mockRejectedValue({
			response: {
				data: {
					error: 'Invalid migration plan',
					problems: ['rename transform #0 requires "from" and "to".'],
				},
			},
		})
		const wrapper = await mountTab()

		await fill(wrapper, 'straat', 'straatnaam')
		await wrapper.find('form').trigger('submit')
		await flushPromises()

		expect(wrapper.find('.refusal').text()).toBe(
			'rename transform #0 requires "from" and "to".',
		)
	})

	it('lists the runs and rolls back only a finished migration', async () => {
		fetchSchemaRuns.mockResolvedValue([
			{
				id: 3,
				type: 'migration',
				state: 'completed',
				plan: [{ op: 'rename', from: 'straat', to: 'straatnaam' }],
				startedBy: 'admin',
			},
			{
				id: 2,
				type: 'migration',
				state: 'rolled-back',
				plan: [{ op: 'renameSchema', from: 'melding', to: 'incident' }],
			},
			{ id: 1, type: 'revalidation', state: 'completed', plan: null },
		])
		rollbackSchemaRun.mockResolvedValue({})
		const wrapper = await mountTab()

		const rows = wrapper
			.findAll('tbody tr')
			.map((row) => row.findAll('td').map((cell) => cell.text()))
		expect(rows.map((row) => row.slice(0, 4))).toEqual([
			['Field', 'straat', 'straatnaam', 'Completed'],
			['Schema', 'melding', 'incident', 'Rolled back'],
			['revalidation', '', '', 'Completed'],
		])
		expect(wrapper.findAll('[data-test="run-rollback"]')).toHaveLength(1)

		await wrapper.find('[data-test="run-rollback"]').trigger('click')
		await flushPromises()
		expect(rollbackSchemaRun).toHaveBeenCalledWith(12, 3)
	})
})

describe('schemaMigrations helpers', () => {
	it('builds a one-step plan with trimmed names', () => {
		expect(renamePlan('field', ' a ', 'b ')).toEqual([
			{ op: 'rename', from: 'a', to: 'b' },
		])
		expect(renamePlan('schema', 'x', 'y')).toEqual([
			{ op: 'renameSchema', from: 'x', to: 'y' },
		])
	})

	it('counts changed pairs, or the object count of a record-type rename', () => {
		expect(affectedCount([{ op: 'renameSchema', objects: 7 }])).toBe(7)
		expect(
			affectedCount([
				{ changed: true },
				{ changed: false },
				{ before: { a: 1 }, after: { b: 1 } },
			]),
		).toBe(2)
	})
})
