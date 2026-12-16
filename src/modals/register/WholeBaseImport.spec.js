import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import ImportRegister from './ImportRegister.vue'
import WholeBaseImport from './WholeBaseImport.vue'
import {
	BASE_PRODUCTS,
	canRollBack,
	isFinished,
	jobProgress,
	jobTables,
	planRows,
	policyFor,
	readableSize,
	tableOutcomes,
	viewCount,
} from './wholeBase.js'

// The "Whole base" option of the import screen (REQ-IPC-006, task 8.4), as its board draws it (REQ-WBB-001).

jest.mock('@nextcloud/axios', () => ({ post: jest.fn(), get: jest.fn() }))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) => url.replace('{id}', params.id),
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) =>
		s.replace(/{(\w+)}/g, (m, k) => (k in vars ? vars[k] : m)),
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
}))
jest.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => ({ uid: 'pjansen', displayName: 'Pieter Jansen' }),
}))
jest.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		props: ['disabled', 'variant'],
		template:
			'<button :disabled="disabled" v-bind="$attrs" @click="$emit(\'click\')"><slot /></button>',
	},
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type'],
		template: '<div :class="\'note-\' + type"><slot /></div>',
	},
	NcCheckboxRadioSwitch: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue', 'value', 'type', 'name'],
		emits: ['update:modelValue'],
		template:
			'<label><input :type="type" :checked="type === \'radio\' ? modelValue === value : modelValue" @change="$emit(\'update:modelValue\', type === \'radio\' ? value : $event.target.checked)"><slot /></label>',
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
		register: {
			title: 'Meldingen openbare ruimte',
			slug: 'meldingen-openbare-ruimte',
			source: 'airtable',
		},
		schemas: {
			Wijken: {
				title: 'Wijken',
				slug: 'wijken',
				columns: { Naam: 'naam' },
				properties: {},
			},
			Meldingen: {
				title: 'Meldingen',
				slug: 'meldingen',
				columns: { Omschrijving: 'omschrijving', Wijk: 'wijk' },
				properties: {},
			},
		},
		relations: [
			{
				schema: 'meldingen',
				property: 'wijk',
				target: 'wijken',
				multiple: false,
			},
		],
		outcomes: [
			{
				table: 'Meldingen',
				row: '3',
				column: 'Wijk',
				missing: '99',
				message: 'Row 3 of "Meldingen" links to row 99.',
			},
		],
	},
	tables: { Wijken: 12, Meldingen: 4812 },
	order: ['Wijken', 'Meldingen'],
	deferredLinks: [],
}

describe('wholeBase helpers', () => {
	it('names what each table becomes, its rows and its link fields', () => {
		expect(planRows(PLAN)).toEqual([
			{
				table: 'Wijken',
				type: 'Wijken',
				isNew: true,
				rows: 12,
				links: [],
				attachments: { count: 0, bytes: 0 },
			},
			{
				table: 'Meldingen',
				type: 'Meldingen',
				isNew: true,
				rows: 4812,
				links: ['Wijk'],
				attachments: { count: 0, bytes: 0 },
			},
		])
		expect(planRows(null)).toEqual([])
	})

	it('shows a history table as skipped, becoming the audit trail of its parent', () => {
		const plan = {
			...PLAN,
			history: { Statushistorie: { parent: 'Meldingen', rows: 1350 } },
		}
		const rows = planRows(plan)

		expect(rows.map((row) => row.table)).toEqual([
			'Wijken',
			'Meldingen',
			'Statushistorie',
		])
		expect(rows[2]).toEqual({
			table: 'Statushistorie',
			type: '',
			isNew: false,
			rows: 1350,
			links: [],
			attachments: { count: 0, bytes: 0 },
			historyOf: 'Meldingen',
		})
	})

	it('reports the audit trail entries a history table became once the import is done', () => {
		const plan = {
			...PLAN,
			history: { Statushistorie: { parent: 'Meldingen', rows: 3 } },
		}
		const running = { state: 'running', report: { tables: [] } }
		const done = {
			state: 'completed',
			report: {
				tables: [
					{ table: 'Wijken', pass: 'rows', created: 12 },
					{ table: 'Meldingen', pass: 'rows', created: 4812 },
				],
				history: [
					{
						table: 'Statushistorie',
						parent: 'Meldingen',
						entries: 2,
						skipped: 1,
					},
				],
			},
		}

		expect(jobTables(plan, running)[2]).toMatchObject({
			table: 'Statushistorie',
			status: 'waiting',
			historyOf: 'Meldingen',
		})
		expect(jobTables(plan, done)[2]).toMatchObject({
			table: 'Statushistorie',
			status: 'done',
			records: 2,
			failed: 1,
			historyOf: 'Meldingen',
		})
	})

	it('turns the checkbox into a policy', () => {
		expect(policyFor(true)).toBe('upsert')
		expect(policyFor(false)).toBe('create-only')
	})

	it('gives every table a status while the job runs and when it is done', () => {
		const running = {
			state: 'running',
			processed: 12,
			total: 4824,
			report: { tables: [{ table: 'Wijken', pass: 'rows', created: 12 }] },
		}
		expect(jobTables(PLAN, running)).toEqual([
			{
				table: 'Wijken',
				status: 'done',
				records: 12,
				failed: 0,
				files: 0,
				filesTooLarge: 0,
				filesNotWritten: 0,
			},
			{
				table: 'Meldingen',
				status: 'running',
				records: 0,
				failed: 0,
				files: 0,
				filesTooLarge: 0,
				filesNotWritten: 0,
			},
		])
		expect(jobProgress(PLAN, running)).toEqual({
			tablesDone: 1,
			tablesTotal: 2,
			rowsDone: 12,
			rowsTotal: 4824,
		})

		const failed = { state: 'failed', report: { error: 'slug taken' } }
		expect(jobTables(PLAN, failed).map((row) => row.status)).toEqual([
			'waiting',
			'waiting',
		])
		expect(
			jobTables(PLAN, { state: 'running', report: [] }).map(
				(row) => row.status,
			),
		).toEqual(['running', 'waiting'])
	})

	it('allows a rollback of a completed import for seven days, once', () => {
		const job = {
			state: 'completed',
			report: { finishedAt: '2026-12-01T10:00:00+00:00' },
		}
		expect(canRollBack(job, new Date('2026-12-08T10:00:00+00:00'))).toBe(true)
		expect(canRollBack(job, new Date('2026-12-08T10:00:01+00:00'))).toBe(false)
		expect(
			canRollBack(
				{ ...job, state: 'failed' },
				new Date('2026-12-02T10:00:00+00:00'),
			),
		).toBe(false)
		expect(
			canRollBack(
				{
					state: 'completed',
					report: { ...job.report, rolledBack: { deleted: 5 } },
				},
				new Date('2026-12-02T10:00:00+00:00'),
			),
		).toBe(false)
		expect(canRollBack({ state: 'completed', report: {} })).toBe(false)
	})

	it('reads each table outcome and whether the job stopped', () => {
		expect(
			tableOutcomes({
				report: {
					tables: [
						{ table: 'Taken', pass: 'rows', created: 3, applied: 3 },
					],
				},
			}),
		).toEqual([
			{
				table: 'Taken',
				pass: 'rows',
				created: 3,
				updated: 0,
				skipped: 0,
				refused: 0,
				failed: 0,
				files: 0,
				filesSkipped: 0,
				filesTooLarge: 0,
			},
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

	it('starts on the first product with an empty form, no plan and no job', () => {
		const wrapper = mount(WholeBaseImport)
		expect(wrapper.vm.$data).toEqual({
			product: BASE_PRODUCTS[0].id,
			file: null,
			address: 'https://app.nocodb.com',
			baseId: '',
			token: '',
			plan: null,
			readAt: null,
			updateExisting: true,
			takeViews: true,
			scope: 'all',
			job: null,
			startedAt: null,
			confirmingRollback: false,
			busy: false,
			error: null,
			timer: null,
		})
	})

	it("offers the board's product tiles and sends the file tile to the one-file import", async () => {
		const wrapper = mount(WholeBaseImport)
		const tiles = wrapper.findAll('.wholeBaseTile').map((tile) => tile.text())

		expect(tiles).toEqual([
			'Airtable',
			'Baserow',
			'NocoDB',
			'Nextcloud Tables',
			'Microsoft Lists',
			'File (CSV, Excel, JSON)',
		])
		expect(
			wrapper
				.find('[data-test="base-product-airtable"]')
				.attributes('aria-pressed'),
		).toBe('true')

		await wrapper
			.find('[data-test="base-product-nextcloud-tables"]')
			.trigger('click')
		expect(wrapper.find('.note-info').text()).toContain(
			'A base from Nextcloud Tables cannot be read yet.',
		)
		expect(wrapper.find('[data-test="base-file"]').exists()).toBe(false)

		await wrapper.find('[data-test="base-product-file"]').trigger('click')
		expect(wrapper.emitted('chooseFile')).toHaveLength(1)
	})

	it('reads a NocoDB base by its id and a personal token, without an export', async () => {
		axios.post.mockResolvedValueOnce({ data: PLAN })
		const wrapper = mount(WholeBaseImport)

		expect(wrapper.find('[data-test="base-token"]').exists()).toBe(false)
		await wrapper.find('[data-test="base-product-nocodb"]').trigger('click')
		expect(wrapper.find('[data-test="base-token"]').attributes('type')).toBe(
			'password',
		)
		expect(wrapper.text()).toContain(
			'Only used for this import and forgotten afterwards.',
		)
		expect(
			wrapper.find('[data-test="base-read"]').attributes('disabled'),
		).toBeDefined()

		await wrapper
			.find('[data-test="base-address"]')
			.setValue('https://noco.example.org')
		await wrapper.find('[data-test="base-id"]').setValue(' pbase1 ')
		await wrapper.find('[data-test="base-token"]').setValue('secret')
		expect(
			wrapper.find('[data-test="base-read"]').attributes('disabled'),
		).toBeUndefined()
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()

		const form = axios.post.mock.calls[0][1]
		expect(form.get('format')).toBe('nocodb')
		expect(form.get('address')).toBe('https://noco.example.org')
		expect(form.get('baseId')).toBe('pbase1')
		expect(form.get('token')).toBe('secret')
		expect(form.get('file')).toBeNull()
		expect(wrapper.find('[data-test="base-summary"]').text()).toContain(
			'Tables: 2',
		)
	})

	it('reads the base, shows what it becomes, imports it and follows the task per table', async () => {
		axios.post.mockResolvedValueOnce({ data: PLAN }).mockResolvedValueOnce({
			data: {
				id: 7,
				state: 'running',
				total: 4824,
				processed: 0,
				report: [],
			},
		})
		axios.get
			.mockResolvedValueOnce({
				data: {
					id: 7,
					state: 'running',
					total: 4824,
					processed: 12,
					report: {
						tables: [{ table: 'Wijken', pass: 'rows', created: 12 }],
					},
				},
			})
			.mockResolvedValueOnce({
				data: {
					id: 7,
					state: 'completed',
					total: 4824,
					processed: 4824,
					report: {
						tables: [
							{ table: 'Wijken', pass: 'rows', created: 12 },
							{
								table: 'Meldingen',
								pass: 'rows',
								created: 4810,
								failed: 2,
							},
						],
						links: PLAN.proposal.outcomes,
					},
				},
			})
		const wrapper = mount(WholeBaseImport)

		await wrapper.find('[data-test="base-product-baserow"]').trigger('click')
		await withFile(wrapper)
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()

		expect(axios.post.mock.calls[0][0]).toBe(
			'/apps/openregister/api/import-previews/base',
		)
		expect(axios.post.mock.calls[0][1].get('format')).toBe('baserow')
		expect(wrapper.find('[data-test="base-summary"]').text()).toContain(
			'Tables: 2',
		)
		expect(wrapper.find('[data-test="base-summary"]').text()).toContain(
			'link fields: 1',
		)
		const proposal = wrapper.find('[data-test="base-proposal"]')
		expect(proposal.text()).toContain('Table in Baserow')
		expect(wrapper.find('[data-test="base-table-Meldingen"]').text()).toContain(
			'Meldingen (new)',
		)
		expect(wrapper.find('[data-test="base-table-Meldingen"]').text()).toContain(
			'link field Wijk becomes a relation',
		)
		expect(proposal.text()).not.toContain('upsert')
		expect(wrapper.find('.note-warning').text()).toContain(
			'Row 3 of "Meldingen" links to row 99.',
		)

		await wrapper
			.find('[data-test="base-update-existing"] input')
			.setValue(false)
		await wrapper.find('[data-test="base-scope-trial"] input').trigger('change')
		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()

		const confirm = axios.post.mock.calls[1]
		expect(confirm[0]).toBe(
			'/apps/openregister/api/import-previews/base/confirm',
		)
		expect(confirm[1].get('policy')).toBe('create-only')
		expect(confirm[1].get('trial')).toBe('true')
		expect(wrapper.find('[data-test="base-outcome"]').text()).toContain(
			'Import task: base Meldingen openbare ruimte',
		)
		expect(wrapper.find('[data-test="base-progress"]').text()).toContain(
			'by Pieter Jansen. Tables: 0 of 2.',
		)
		expect(wrapper.find('[data-test="base-outcome-Wijken"]').text()).toContain(
			'Running',
		)
		expect(wrapper.find('[data-test="base-proposal"]').exists()).toBe(false)

		jest.advanceTimersByTime(2000)
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith('/apps/openregister/api/bulk-jobs/7')
		expect(wrapper.find('[data-test="base-outcome-Wijken"]').text()).toContain(
			'Completed',
		)
		expect(
			wrapper.find('[data-test="base-outcome-Meldingen"]').text(),
		).toContain('Running')
		expect(wrapper.find('[data-test="base-progress"]').text()).toContain(
			'Tables: 1 of 2.',
		)

		jest.advanceTimersByTime(2000)
		await flushPromises()

		expect(
			wrapper.find('[data-test="base-outcome-Meldingen"]').text(),
		).toContain('records')
		expect(
			wrapper.find('[data-test="base-outcome-Meldingen"]').text(),
		).toContain('Not imported: 2')
		expect(wrapper.find('[data-test="base-progress"]').text()).toContain(
			'Completed',
		)
		jest.advanceTimersByTime(4000)
		expect(axios.get).toHaveBeenCalledTimes(2)
	})

	it('rolls a finished import back after a confirmation', async () => {
		const finishedAt = new Date().toISOString()
		const report = {
			finishedAt,
			tables: [
				{ table: 'Wijken', pass: 'rows', created: 12, createdUuids: [] },
			],
		}
		axios.post
			.mockResolvedValueOnce({ data: PLAN })
			.mockResolvedValueOnce({
				data: {
					id: 9,
					state: 'completed',
					total: 12,
					processed: 12,
					report,
				},
			})
			.mockResolvedValueOnce({
				data: {
					id: 9,
					state: 'completed',
					total: 12,
					processed: 12,
					report: { ...report, rolledBack: { deleted: 12, skipped: 0 } },
				},
			})
		const wrapper = mount(WholeBaseImport)
		await withFile(wrapper)
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()
		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('.wholeBaseFootnote').text()).toContain(
			'Rolling back is possible until 7 days after the task finished.',
		)
		await wrapper.find('[data-test="base-rollback"]').trigger('click')
		expect(wrapper.find('[data-test="base-rollback-confirm"]').text()).toContain(
			'Remove the records this import created?',
		)
		expect(axios.post).toHaveBeenCalledTimes(2)

		await wrapper.find('[data-test="base-rollback-do"]').trigger('click')
		await flushPromises()

		expect(axios.post.mock.calls[2][0]).toBe(
			'/apps/openregister/api/import-previews/base/9/rollback',
		)
		expect(wrapper.find('[data-test="base-rolled-back"]').text()).toContain(
			'Records removed: 12',
		)
		expect(wrapper.find('[data-test="base-rollback"]').exists()).toBe(false)
	})

	it('shows the reason the server gives for a base it cannot read', async () => {
		axios.post.mockRejectedValueOnce({
			response: {
				data: { error: 'readable formats: baserow, airtable, nocodb.' },
			},
		})
		const wrapper = mount(WholeBaseImport)

		await withFile(wrapper)
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('.note-error').text()).toContain(
			'readable formats: baserow, airtable, nocodb.',
		)
		expect(wrapper.find('[data-test="base-proposal"]').exists()).toBe(false)
	})

	it('names the error of a failed import', async () => {
		axios.post.mockResolvedValueOnce({ data: PLAN }).mockResolvedValueOnce({
			data: { id: 8, state: 'failed', report: { error: 'slug taken' } },
		})
		const wrapper = mount(WholeBaseImport)
		await withFile(wrapper)
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()
		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('.note-error').text()).toContain(
			'Import failed: slug taken',
		)
		expect(axios.post.mock.calls[1][1].get('policy')).toBe('upsert')
		expect(axios.post.mock.calls[1][1].get('trial')).toBe('false')
	})
})

describe("taking the base's views over (task 3.1)", () => {
	const WITH_VIEWS = {
		...PLAN,
		views: { Wijken: [], Meldingen: ['Alle meldingen', 'Per wijk'] },
	}

	beforeEach(() => {
		axios.post.mockReset()
		axios.get.mockReset()
	})

	async function readAndConfirm(wrapper, untick) {
		const file = new File(['{}'], 'base.json', { type: 'application/json' })
		const input = wrapper.find('[data-test="base-file"]')
		Object.defineProperty(input.element, 'files', { value: [file] })
		await input.trigger('change')
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()
		if (untick) {
			await wrapper.find('[data-test="base-take-views"] input').setValue(false)
		}
		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()
	}

	it('counts the views of every table', () => {
		expect(viewCount(WITH_VIEWS)).toBe(2)
		expect(viewCount(PLAN)).toBe(0)
		expect(viewCount(null)).toBe(0)
	})

	it('offers the views with their count, sends them and says how many were saved', async () => {
		axios.post
			.mockResolvedValueOnce({ data: WITH_VIEWS })
			.mockResolvedValueOnce({
				data: {
					id: 9,
					state: 'completed',
					report: {
						tables: [],
						views: { saved: 2, failed: 0, ids: [1, 2] },
					},
				},
			})
		const wrapper = mount(WholeBaseImport)
		await readAndConfirm(wrapper, false)

		expect(axios.post.mock.calls[1][1].get('views')).toBe('true')
		expect(wrapper.find('[data-test="base-views-saved"]').text()).toBe(
			'Saved views: 2',
		)
	})

	it('sends no views when the box is unticked, and offers none for a base without views', async () => {
		axios.post
			.mockResolvedValueOnce({ data: WITH_VIEWS })
			.mockResolvedValueOnce({
				data: { id: 9, state: 'completed', report: { tables: [] } },
			})
		const wrapper = mount(WholeBaseImport)
		await readAndConfirm(wrapper, true)
		expect(axios.post.mock.calls[1][1].get('views')).toBe('false')

		axios.post.mockReset()
		axios.post.mockResolvedValueOnce({ data: PLAN })
		const other = mount(WholeBaseImport)
		const file = new File(['{}'], 'base.json', { type: 'application/json' })
		const input = other.find('[data-test="base-file"]')
		Object.defineProperty(input.element, 'files', { value: [file] })
		await input.trigger('change')
		await other.find('[data-test="base-read"]').trigger('click')
		await flushPromises()
		expect(other.find('[data-test="base-take-views"]').exists()).toBe(false)
	})
})

describe('ImportRegister whole base option', () => {
	it('opens on a single file and switches to the whole base', () => {
		const state = ImportRegister.data.call({})
		expect(state.importMode).toBe('file')
		expect(
			ImportRegister.computed.isWholeBase.call({ importMode: 'file' }),
		).toBe(false)
		expect(
			ImportRegister.computed.isWholeBase.call({ importMode: 'base' }),
		).toBe(true)
		expect(ImportRegister.components.WholeBaseImport).toBe(WholeBaseImport)
	})
})

describe('attachments become files (tasks 2.1, 2.2)', () => {
	const WITH_FILES = {
		...PLAN,
		attachments: {
			Wijken: { count: 0, bytes: 0 },
			Meldingen: { count: 38, bytes: 1288490189 },
		},
	}

	it('names the attachments and their size per table, and what became of them', () => {
		expect(planRows(WITH_FILES)[1].attachments).toEqual({
			count: 38,
			bytes: 1288490189,
		})
		expect(readableSize(1288490189)).toBe('1.2 GB')
		expect(readableSize(2048)).toBe('2 KB')
		expect(readableSize(0)).toBe('0 B')

		const done = {
			state: 'completed',
			report: {
				tables: [
					{
						table: 'Meldingen',
						pass: 'rows',
						created: 38,
						files: 36,
						filesSkipped: 3,
						filesTooLarge: 2,
					},
				],
			},
		}
		expect(jobTables(WITH_FILES, done)[1]).toEqual({
			table: 'Meldingen',
			status: 'done',
			records: 38,
			failed: 0,
			files: 36,
			filesTooLarge: 2,
			filesNotWritten: 1,
		})
	})

	it("shows the board's remark in step 2 and the files in the outcome", async () => {
		axios.post.mockReset()
		axios.post
			.mockResolvedValueOnce({ data: WITH_FILES })
			.mockResolvedValueOnce({
				data: {
					id: 8,
					state: 'completed',
					report: {
						tables: [
							{ table: 'Wijken', pass: 'rows', created: 12 },
							{
								table: 'Meldingen',
								pass: 'rows',
								created: 38,
								files: 36,
								filesSkipped: 2,
								filesTooLarge: 2,
							},
						],
					},
				},
			})
		const wrapper = mount(WholeBaseImport)
		const file = new File(['{}'], 'base.json', { type: 'application/json' })
		const input = wrapper.find('[data-test="base-file"]')
		Object.defineProperty(input.element, 'files', { value: [file] })
		await input.trigger('change')
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('[data-test="base-attachments-Meldingen"]').text()).toBe(
			'attachments become files (1.2 GB)',
		)
		expect(wrapper.find('[data-test="base-attachments-Wijken"]').exists()).toBe(
			false,
		)

		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()

		const outcome = wrapper.find('[data-test="base-outcome-Meldingen"]').text()
		expect(outcome).toContain('files')
		expect(outcome).toContain('attachments too large (skipped)')
		expect(outcome).not.toContain('not written')
	})
})

describe('a history table becomes the audit trail of its parent (task 2.1)', () => {
	it("shows it as skipped with the board's remark, and what it became in the outcome", async () => {
		axios.post.mockReset()
		axios.post
			.mockResolvedValueOnce({
				data: {
					...PLAN,
					history: { Statushistorie: { parent: 'Meldingen', rows: 1350 } },
				},
			})
			.mockResolvedValueOnce({
				data: {
					id: 9,
					state: 'completed',
					report: {
						tables: [
							{ table: 'Wijken', pass: 'rows', created: 12 },
							{ table: 'Meldingen', pass: 'rows', created: 4812 },
						],
						history: [
							{
								table: 'Statushistorie',
								parent: 'Meldingen',
								entries: 1350,
								skipped: 0,
							},
						],
					},
				},
			})
		const wrapper = mount(WholeBaseImport)
		const file = new File(['{}'], 'base.json', { type: 'application/json' })
		const input = wrapper.find('[data-test="base-file"]')
		Object.defineProperty(input.element, 'files', { value: [file] })
		await input.trigger('change')
		await wrapper.find('[data-test="base-read"]').trigger('click')
		await flushPromises()

		const row = wrapper.find('[data-test="base-table-Statushistorie"]').text()
		expect(row).toContain('skipped')
		expect(row).toContain('becomes audit trail on Meldingen')
		expect(row).not.toContain('(new)')

		await wrapper.find('[data-test="base-confirm"]').trigger('click')
		await flushPromises()

		const outcome = wrapper
			.find('[data-test="base-outcome-Statushistorie"]')
			.text()
		expect(outcome).toContain('records')
		expect(outcome).toContain('becomes audit trail on Meldingen')
	})
})
