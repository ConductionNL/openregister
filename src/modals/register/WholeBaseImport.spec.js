import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import ImportRegister from './ImportRegister.vue'
import WholeBaseImport from './WholeBaseImport.vue'
import { canRollBack, isFinished, jobProgress, jobTables, planRows, policyFor, tableOutcomes } from './wholeBase.js'

// The "Whole base" option of the import screen (REQ-IPC-006, task 8.4), as its board draws it (REQ-WBB-001).

jest.mock('@nextcloud/axios', () => ({ post: jest.fn(), get: jest.fn() }))
jest.mock('@nextcloud/router', () => ({ generateUrl: (url, params = {}) => url.replace('{id}', params.id) }))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) => s.replace(/{(\w+)}/g, (m, k) => (k in vars ? vars[k] : m)),
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
}))
jest.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'pjansen', displayName: 'Pieter Jansen' }) }))
jest.mock('@nextcloud/vue', () => ({
	NcButton: { name: 'NcButton', emits: ['click'], props: ['disabled', 'variant'], template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>' },
	NcNoteCard: { name: 'NcNoteCard', props: ['type'], template: '<div :class="\'note-\' + type"><slot /></div>' },
	NcCheckboxRadioSwitch: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue', 'value', 'type', 'name'],
		emits: ['update:modelValue'],
		template: '<label><input :type="type" :checked="type === \'radio\' ? modelValue === value : modelValue" @change="$emit(\'update:modelValue\', type === \'radio\' ? value : $event.target.checked)"><slot /></label>',
	},
}))
jest.mock('../../store/store.js', () => ({}))
jest.mock('vue-material-design-icons/Cancel.vue', () => ({}))
jest.mock('vue-material-design-icons/ChevronDown.vue', () => ({}))
jest.mock('vue-material-design-icons/Import.vue', () => ({}))
jest.mock('vue-material-design-icons/Upload.vue', () => ({}))

const PLAN = {
	format: 'airtable',
	proposal: {
		register: { title: 'Meldingen openbare ruimte', slug: 'meldingen-openbare-ruimte', source: 'airtable' },
		schemas: {
			Wijken: { title: 'Wijken', slug: 'wijken', columns: { Naam: 'naam' }, properties: {} },
			Meldingen: { title: 'Meldingen', slug: 'meldingen', columns: { Omschrijving: 'omschrijving', Wijk: 'wijk' }, properties: {} },
		},
		relations: [{ schema: 'meldingen', property: 'wijk', target: 'wijken', multiple: false }],
		outcomes: [{ table: 'Meldingen', row: '3', column: 'Wijk', missing: '99', message: 'Row 3 of "Meldingen" links to row 99.' }],
	},
	tables: { Wijken: 12, Meldingen: 4812 },
	order: ['Wijken', 'Meldingen'],
	deferredLinks: [],
}

describe('wholeBase helpers', () => {
	it('names what each table becomes, its rows and its link fields', () => {
		expect(planRows(PLAN)).toEqual([
			{ table: 'Wijken', type: 'Wijken', isNew: true, rows: 12, links: [] },
			{ table: 'Meldingen', type: 'Meldingen', isNew: true, rows: 4812, links: ['Wijk'] },
		])
		expect(planRows(null)).toEqual([])
	})

	it('turns the checkbox into a policy', () => {
		expect(policyFor(true)).toBe('upsert')
		expect(policyFor(false)).toBe('create-only')
	})

	it('gives every table a status while the job runs and when it is done', () => {
		const running = { state: 'running', processed: 12, total: 4824, report: { tables: [{ table: 'Wijken', pass: 'rows', created: 12 }] } }
		expect(jobTables(PLAN, running)).toEqual([
			{ table: 'Wijken', status: 'done', records: 12, failed: 0 },
			{ table: 'Meldingen', status: 'running', records: 0, failed: 0 },
		])
		expect(jobProgress(PLAN, running)).toEqual({ tablesDone: 1, tablesTotal: 2, rowsDone: 12, rowsTotal: 4824 })

		const failed = { state: 'failed', report: { error: 'slug taken' } }
		expect(jobTables(PLAN, failed).map((row) => row.status)).toEqual(['waiting', 'waiting'])
		expect(jobTables(PLAN, { state: 'running', report: [] }).map((row) => row.status)).toEqual(['running', 'waiting'])
	})

	it('reads each table outcome and whether the job stopped', () => {
		expect(tableOutcomes({ report: { tables: [{ table: 'Taken', pass: 'rows', created: 3, applied: 3 }] } })).toEqual([
			{ table: 'Taken', pass: 'rows', created: 3, updated: 0, skipped: 0, refused: 0, failed: 0 },
		])
		expect(tableOutcomes(null)).toEqual([])
		expect(isFinished({ state: 'running' })).toBe(false)
		expect(isFinished({ state: 'failed' })).toBe(true)
	})
})

describe('WholeBaseImport', () => {
	beforeEach(() => {
		jest.useFakeTimers()
		axios.post.mockReset()
		axios.get.mockReset()
	})

	afterEach(() => {
		jest.useRealTimers()
	})

	async function withFile(wrapper) {
		const file = new File(['{}'], 'base.json', { type: 'application/json' })
		const input = wrapper.find('[data-test="base-file"]')
		Object.defineProperty(input.element, 'files', { value: [file] })
		await input.trigger('change')
	}

	it('offers the board\'s product tiles and sends the file tile to the one-file import', async () => {
		const wrapper = mount(WholeBaseImport)
		const tiles = wrapper.findAll('.wholeBaseTile').map((tile) => tile.text())

		expect(tiles).toEqual(['Airtable', 'Baserow', 'NocoDB', 'Nextcloud Tables', 'Microsoft Lists', 'File (CSV, Excel, JSON)'])
		expect(wrapper.find('[data-test="base-product-airtable"]').attributes('aria-pressed')).toBe('true')

		await wrapper.find('[data-test="base-product-nextcloud-tables"]').trigger('click')
		expect(wrapper.find('.note-info').text()).toContain('A base from Nextcloud Tables cannot be read yet.')
		expect(wrapper.find('[data-test="base-file"]').exists()).toBe(false)

		await wrapper.find('[data-test="base-product-file"]').trigger('click')
		expect(wrapper.emitted('chooseFile')).toHaveLength(1)
	})

	it('reads the base, shows what it becomes, imports it and follows the task per table', async () => {
		axios.post.mockResolvedValueOnce({ data: PLAN }).mockResolvedValueOnce({ data: { id: 7, state: 'running', total: 4824, processed: 0, report: [] } })
		axios.get
			.mockResolvedValueOnce({
				data: { id: 7, state: 'running', total: 4824, processed: 12, report: { tables: [{ table: 'Wijken', pass: 'rows', created: 12 }] } },
			})
			.mockResolvedValueOnce({
				data: {
					id: 7,
					state: 'completed',
					total: 4824,
					processed: 4824,
					report: { tables: [{ table: 'Wijken', pass: 'rows', created: 12 }, { table: 'Meldingen', pass: 'rows', created: 4810, failed: 2 }], links: PLAN.proposal.outcomes },
				},
			})
		const wrapper = mount(WholeBaseImport)

		await wrapper.find('[data-test="base-product-baserow"]').trigger('click')
		await withFile(wrapper)
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()

		expect(axios.post.mock.calls[0][0]).toBe('/apps/openregister/api/import-previews/base')
		expect(axios.post.mock.calls[0][1].get('format')).toBe('baserow')
		expect(wrapper.find('[data-test="base-summary"]').text()).toContain('Tables: 2')
		expect(wrapper.find('[data-test="base-summary"]').text()).toContain('link fields: 1')
		const proposal = wrapper.find('[data-test="base-proposal"]')
		expect(proposal.text()).toContain('Table in Baserow')
		expect(wrapper.find('[data-test="base-table-Meldingen"]').text()).toContain('Meldingen (new)')
		expect(wrapper.find('[data-test="base-table-Meldingen"]').text()).toContain('link field Wijk becomes a relation')
		expect(proposal.text()).not.toContain('upsert')
		expect(wrapper.find('.note-warning').text()).toContain('Row 3 of "Meldingen" links to row 99.')

		await wrapper.find('[data-test="base-update-existing"] input').setValue(false)
		await wrapper.find('[data-test="base-scope-trial"] input').trigger('change')
		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()

		const confirm = axios.post.mock.calls[1]
		expect(confirm[0]).toBe('/apps/openregister/api/import-previews/base/confirm')
		expect(confirm[1].get('policy')).toBe('create-only')
		expect(confirm[1].get('trial')).toBe('true')
		expect(wrapper.find('[data-test="base-outcome"]').text()).toContain('Import task: base Meldingen openbare ruimte')
		expect(wrapper.find('[data-test="base-progress"]').text()).toContain('by Pieter Jansen. Tables: 0 of 2.')
		expect(wrapper.find('[data-test="base-outcome-Wijken"]').text()).toContain('Running')
		expect(wrapper.find('[data-test="base-proposal"]').exists()).toBe(false)

		jest.advanceTimersByTime(2000)
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith('/apps/openregister/api/bulk-jobs/7')
		expect(wrapper.find('[data-test="base-outcome-Wijken"]').text()).toContain('Completed')
		expect(wrapper.find('[data-test="base-outcome-Meldingen"]').text()).toContain('Running')
		expect(wrapper.find('[data-test="base-progress"]').text()).toContain('Tables: 1 of 2.')

		jest.advanceTimersByTime(2000)
		await flushPromises()

		expect(wrapper.find('[data-test="base-outcome-Meldingen"]').text()).toContain('records')
		expect(wrapper.find('[data-test="base-outcome-Meldingen"]').text()).toContain('Not imported: 2')
		expect(wrapper.find('[data-test="base-progress"]').text()).toContain('Completed')
		jest.advanceTimersByTime(4000)
		expect(axios.get).toHaveBeenCalledTimes(2)
	})

	it('shows the reason the server gives for a base it cannot read', async () => {
		axios.post.mockRejectedValueOnce({ response: { data: { error: 'readable formats: baserow, airtable, nocodb.' } } })
		const wrapper = mount(WholeBaseImport)

		await withFile(wrapper)
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('.note-error').text()).toContain('readable formats: baserow, airtable, nocodb.')
		expect(wrapper.find('[data-test="base-proposal"]').exists()).toBe(false)
	})

	it('names the error of a failed import', async () => {
		axios.post.mockResolvedValueOnce({ data: PLAN }).mockResolvedValueOnce({ data: { id: 8, state: 'failed', report: { error: 'slug taken' } } })
		const wrapper = mount(WholeBaseImport)
		await withFile(wrapper)
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()
		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('.note-error').text()).toContain('Import failed: slug taken')
		expect(axios.post.mock.calls[1][1].get('policy')).toBe('upsert')
		expect(axios.post.mock.calls[1][1].get('trial')).toBe('false')
	})
})

describe('rolling a base import back (task 4.2)', () => {
	const FINISHED = '2026-12-05T14:40:00+00:00'

	beforeEach(() => {
		axios.post.mockReset()
		axios.get.mockReset()
	})

	async function withFile(wrapper) {
		const file = new File(['{}'], 'base.json', { type: 'application/json' })
		const input = wrapper.find('[data-test="base-file"]')
		Object.defineProperty(input.element, 'files', { value: [file] })
		await input.trigger('change')
	}

	it('applies to a completed import for seven days, once', () => {
		const job = { state: 'completed', report: { finishedAt: FINISHED } }
		expect(canRollBack(job, new Date('2026-12-12T14:39:00Z'))).toBe(true)
		expect(canRollBack(job, new Date('2026-12-12T14:41:00Z'))).toBe(false)
		expect(canRollBack({ ...job, state: 'failed' }, new Date('2026-12-06T00:00:00Z'))).toBe(false)
		expect(canRollBack({ state: 'completed', report: { finishedAt: FINISHED, rolledBack: { deleted: 3 } } }, new Date('2026-12-06T00:00:00Z'))).toBe(false)
		expect(canRollBack({ state: 'completed', report: {} })).toBe(false)
		expect(canRollBack(null)).toBe(false)
	})

	it('asks first, then rolls the import back and says how many records went', async () => {
		const finishedAt = new Date().toISOString()
		axios.post
			.mockResolvedValueOnce({ data: PLAN })
			.mockResolvedValueOnce({ data: { id: 8, state: 'completed', report: { finishedAt, tables: [] } } })
			.mockResolvedValueOnce({ data: { id: 8, state: 'completed', report: { finishedAt, tables: [], rolledBack: { deleted: 5, skipped: 0 } } } })
		const wrapper = mount(WholeBaseImport)
		await withFile(wrapper)
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()
		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()

		expect(wrapper.text()).toContain('Rolling back is possible up to 7 days after the task finishes.')
		await wrapper.find('[data-test="base-rollback"]').trigger('click')
		expect(axios.post).toHaveBeenCalledTimes(2)
		expect(wrapper.find('[data-test="base-rollback-confirm"]').exists()).toBe(true)

		await wrapper.find('[data-test="base-rollback-yes"]').trigger('click')
		await flushPromises()

		expect(axios.post.mock.calls[2][0]).toBe('/apps/openregister/api/import-previews/base/8/rollback')
		expect(wrapper.find('[data-test="base-rolled-back"]').text()).toContain('Rolled back. Records removed: 5.')
		expect(wrapper.find('[data-test="base-rollback"]').exists()).toBe(false)
	})
})

describe('ImportRegister whole base option', () => {
	it('opens on a single file and switches to the whole base', () => {
		const state = ImportRegister.data.call({})
		expect(state.importMode).toBe('file')
		expect(ImportRegister.computed.isWholeBase.call({ importMode: 'file' })).toBe(false)
		expect(ImportRegister.computed.isWholeBase.call({ importMode: 'base' })).toBe(true)
		expect(ImportRegister.components.WholeBaseImport).toBe(WholeBaseImport)
	})
})
