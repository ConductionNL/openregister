import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import ImportRegister from './ImportRegister.vue'
import WholeBaseImport from './WholeBaseImport.vue'
import { editableNames, isFinished, proposalChanges, relationLines, tableOutcomes } from './wholeBase.js'

// The "Whole base" option of the import screen (REQ-IPC-006, task 8.4).

jest.mock('@nextcloud/axios', () => ({ post: jest.fn(), get: jest.fn() }))
jest.mock('@nextcloud/router', () => ({ generateUrl: (url, params = {}) => url.replace('{id}', params.id) }))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) => s.replace(/{(\w+)}/g, (m, k) => (k in vars ? vars[k] : m)),
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
}))
jest.mock('@nextcloud/vue', () => ({
	NcButton: { name: 'NcButton', emits: ['click'], props: ['disabled', 'variant'], template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>' },
	NcNoteCard: { name: 'NcNoteCard', props: ['type'], template: '<div :class="\'note-\' + type"><slot /></div>' },
}))
jest.mock('../../store/store.js', () => ({}))
jest.mock('vue-material-design-icons/Cancel.vue', () => ({}))
jest.mock('vue-material-design-icons/ChevronDown.vue', () => ({}))
jest.mock('vue-material-design-icons/Import.vue', () => ({}))
jest.mock('vue-material-design-icons/Upload.vue', () => ({}))

const PLAN = {
	format: 'baserow',
	proposal: {
		register: { title: 'Projectbeheer', slug: 'projectbeheer', source: 'baserow' },
		schemas: {
			Projecten: { title: 'Projecten', slug: 'projecten', columns: {}, properties: {} },
			Taken: { title: 'Taken', slug: 'taken', columns: {}, properties: {} },
		},
		relations: [{ schema: 'taken', property: 'project', target: 'projecten', multiple: false }],
		outcomes: [{ table: 'Taken', row: '3', column: 'Project', missing: '99', message: 'Row 3 of "Taken" links to row 99.' }],
	},
	tables: { Projecten: 2, Taken: 1 },
	order: ['Projecten', 'Taken'],
	deferredLinks: [],
}

describe('wholeBase helpers', () => {
	it('sends only the names the administrator changed', () => {
		const names = editableNames(PLAN)
		expect(proposalChanges(PLAN, names)).toEqual({})

		names.register.title = ' Projecten 2026 '
		names.schemas.Taken.slug = 'taak'
		names.schemas.Projecten.title = ''
		expect(proposalChanges(PLAN, names)).toEqual({
			register: { title: 'Projecten 2026' },
			schemas: { Taken: { slug: 'taak' } },
		})
	})

	it('lists each relation and each table outcome', () => {
		expect(relationLines(PLAN)).toEqual(['taken.project → projecten'])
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

	it('reads the base, shows the proposal, confirms it and follows the job to its outcome', async () => {
		axios.post.mockResolvedValueOnce({ data: PLAN }).mockResolvedValueOnce({ data: { id: 7, state: 'running', report: [] } })
		axios.get.mockResolvedValueOnce({
			data: {
				id: 7,
				state: 'completed',
				report: { tables: [{ table: 'Projecten', pass: 'rows', created: 2 }, { table: 'Taken', pass: 'rows', created: 3 }], links: PLAN.proposal.outcomes },
			},
		})
		const wrapper = mount(WholeBaseImport)

		await wrapper.find('[data-test="base-format"]').setValue('airtable')
		await withFile(wrapper)
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()

		expect(axios.post.mock.calls[0][0]).toBe('/apps/openregister/api/import-previews/base')
		expect(axios.post.mock.calls[0][1].get('format')).toBe('airtable')
		expect(wrapper.find('[data-test="base-proposal"]').text()).toContain('taken.project → projecten')
		expect(wrapper.find('[data-test="base-table-Projecten"]').text()).toContain('2 objects')
		expect(wrapper.find('.note-warning').text()).toContain('Row 3 of "Taken" links to row 99.')

		await wrapper.find('[data-test="base-register-title"]').setValue('Projecten 2026')
		await wrapper.find('[data-test="base-policy"]').setValue('create-only')
		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()

		const confirm = axios.post.mock.calls[1]
		expect(confirm[0]).toBe('/apps/openregister/api/import-previews/base/confirm')
		expect(confirm[1].get('policy')).toBe('create-only')
		expect(JSON.parse(confirm[1].get('proposal'))).toEqual({ register: { title: 'Projecten 2026' } })
		expect(wrapper.find('[data-test="base-outcome"]').text()).toContain('Importing the base')

		jest.advanceTimersByTime(2000)
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith('/apps/openregister/api/bulk-jobs/7')
		expect(wrapper.find('.note-success').text()).toContain('The base was imported.')
		expect(wrapper.find('[data-test="base-outcome-Taken"]').text()).toContain('Imported 3, skipped 0, failed 0')
		jest.advanceTimersByTime(4000)
		expect(axios.get).toHaveBeenCalledTimes(1)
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
