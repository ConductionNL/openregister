import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
/**
 * FlowTaskDetail: the task read and its not-found states, the state, priority,
 * due and assignee wording, the subject link, and the claim and complete verbs.
 *
 * @spec exclude Unit tests of the flow task detail page.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { flushPromises, mount } from '@vue/test-utils'
import FlowTaskDetail from './FlowTaskDetail.vue'

jest.mock('@nextcloud/auth', () => ({ __esModule: true, getCurrentUser: jest.fn() }))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), patch: jest.fn() },
}))
jest.mock('@nextcloud/dialogs', () => ({ __esModule: true, showError: jest.fn() }))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: (path) => path,
}))
jest.mock('@nextcloud/vue', () =>
	jest.requireActual('../../../tests/unit/support/ncGolden.js').ncLibrary(),
)
jest.mock('@conduction/nextcloud-vue', () => {
	const { h } = jest.requireActual('vue')
	return {
		__esModule: true,
		// The form fields as the page hands them over: each field's value and flag on a row.
		CnTaskFormFields: {
			name: 'CnTaskFormFields',
			props: ['form', 'values', 'errors', 'idPrefix'],
			emits: ['answer'],
			render() {
				return h(
					'div',
					{ 'data-stub': 'task-form-fields' },
					(this.form.fields || []).map((field) =>
						h('p', {
							'data-field': field.field,
							'data-value': String(this.values[field.field] ?? ''),
							'data-error': String(this.errors[field.field] ?? ''),
						}),
					),
				)
			},
		},
	}
})

const TASK = {
	uuid: 'task-1',
	title: 'Review the request',
	description: 'Check the attachments',
	state: 'active',
	priority: 'high',
	dueAt: '2026-11-20T00:00:00Z',
	daysUntilDue: 3,
	assignee: 'alice',
	requester: 'bob',
	appId: 'dossiq',
	outcome: 'approved',
	subject: { title: 'Case 12', register: 1, schema: 2, uuid: 'obj-1' },
	outcomes: [{ id: 'approve', label: 'Approve' }, 'reject'],
}

/**
 * Mount the page for one task uuid.
 *
 * @param {string} uuid The route uuid.
 * @return {object} The wrapper.
 */
function mountPage(uuid = 'task-1') {
	return mount(FlowTaskDetail, {
		global: {
			mocks: {
				$route: { params: { uuid } },
				t: (app, text, vars) =>
					vars ? text.replace(/\{(\w+)\}/g, (m, k) => vars[k]) : text,
				n: (app, one, many, count, vars) =>
					(count === 1 ? one : many).replace(
						/\{(\w+)\}/g,
						(m, k) => vars[k],
					),
			},
			stubs: {
				RouterLink: {
					props: ['to'],
					template: '<a :data-to="JSON.stringify(to)"><slot /></a>',
				},
			},
		},
	})
}

/**
 * The task reads the page made, leaving out the audit reads.
 *
 * @return {Array<string>} The task URLs read.
 */
function taskReads() {
	return axios.get.mock.calls
		.map((call) => call[0])
		.filter((url) => !url.endsWith('/audit'))
}

/**
 * Mount the page over one task and wait for the read.
 *
 * @param {object} task The task the read returns.
 * @return {Promise<object>} The wrapper.
 */
async function pageWith(task) {
	axios.get.mockResolvedValue({ data: task })
	const wrapper = mountPage()
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	jest.clearAllMocks()
	getCurrentUser.mockReturnValue({ uid: 'alice' })
})

describe('FlowTaskDetail read', () => {
	it('reads the task and renders its facts', async () => {
		const wrapper = await pageWith(TASK)

		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks/task-1',
		)
		expect(wrapper.find('[data-testid="task-title"]').text()).toBe(
			'Review the request',
		)
		expect(wrapper.text()).toContain('Check the attachments')
		const cells = wrapper.findAll('td').map((td) => td.text())
		expect(cells).toEqual([
			'In progress',
			'High',
			'Due in 3 days',
			'alice',
			'bob',
			'dossiq',
			'Approved',
			'Case 12',
		])
		expect(
			JSON.parse(
				wrapper
					.find('[data-testid="task-subject-link"]')
					.attributes('data-to'),
			),
		).toEqual({
			name: 'objectDetail',
			params: { register: '1', schema: '2', id: 'obj-1' },
		})
	})

	it('renders the not-found state on a 404 without a toast', async () => {
		axios.get.mockRejectedValue({ response: { status: 404 } })
		const wrapper = mountPage()
		await flushPromises()

		expect(wrapper.find('[data-stub="empty"]').text()).toContain('No such task')
		expect(showError).not.toHaveBeenCalled()
	})

	it('toasts and renders not-found when the read fails otherwise', async () => {
		const error = jest.spyOn(console, 'error').mockImplementation(() => {})
		axios.get.mockRejectedValue({ response: { status: 500 } })
		const wrapper = mountPage()
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Could not load the task')
		expect(wrapper.find('[data-stub="empty"]').exists()).toBe(true)
		error.mockRestore()
	})

	it('reloads when the route moves to another task', async () => {
		axios.get.mockResolvedValue({ data: TASK })
		const wrapper = mountPage()
		await flushPromises()

		wrapper.vm.$options.watch['$route.params.uuid'].call(wrapper.vm)
		await flushPromises()

		expect(taskReads()).toHaveLength(2)
	})

	it('lists the audit trail under the details, naming who a step was on behalf of', async () => {
		axios.get.mockImplementation((url) =>
			Promise.resolve(
				url.endsWith('/audit')
					? {
							data: {
								results: [
									{
										id: 1,
										action: 'create',
										actor: 'admin',
										onBehalfOf: null,
										reason: null,
										created: '2026-12-05T12:00:00Z',
									},
									{
										id: 2,
										action: 'substitute',
										actor: 'absence:2',
										onBehalfOf: 'j.devries',
										reason: "'j.devries' is absent; 'p.bakker' stands in.",
										created: '2026-12-05T12:00:01Z',
									},
								],
							},
						}
					: { data: TASK },
			),
		)
		const wrapper = mountPage()
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks/task-1/audit',
		)
		const row = wrapper.find(
			'[data-testid="task-audit"] tr[data-action="substitute"]',
		)
		expect(row.exists()).toBe(true)
		expect(row.text()).toContain('absence:2 (j.devries)')
		expect(row.text()).toContain("'p.bakker' stands in.")
	})

	it('keeps the task on screen and hides the audit when the audit cannot be read', async () => {
		const warn = jest.spyOn(console, 'warn').mockImplementation(() => {})
		axios.get.mockImplementation((url) =>
			url.endsWith('/audit')
				? Promise.reject(new Error('nope'))
				: Promise.resolve({ data: TASK }),
		)
		const wrapper = mountPage()
		await flushPromises()

		expect(wrapper.find('[data-testid="task-title"]').text()).toBe(
			'Review the request',
		)
		expect(wrapper.find('[data-testid="task-audit"]').exists()).toBe(false)
		warn.mockRestore()
	})
})

describe('FlowTaskDetail wording', () => {
	it.each([
		['available', 'Available'],
		['enabled', 'Ready to claim'],
		['completed', 'Completed'],
		['terminated', 'Terminated'],
		['disabled', 'Disabled'],
		['paused', 'paused'],
	])('labels state %s', async (state, label) => {
		const wrapper = await pageWith({ uuid: 'x', state })
		expect(wrapper.find('[data-testid="task-state"]').text()).toBe(label)
	})

	it.each([
		['low', 'Low'],
		['normal', 'Normal'],
		['urgent', 'Urgent'],
		['odd', 'odd'],
		[undefined, ''],
	])('labels priority %s', async (priority, label) => {
		const wrapper = await pageWith({ uuid: 'x', priority })
		expect(wrapper.vm.priorityLabel).toBe(label)
	})

	it.each([
		[{ overdue: true, daysOverdue: 1 }, 'Overdue by 1 day'],
		[{ overdue: true, daysOverdue: 4 }, 'Overdue by 4 days'],
		[{ overdue: true }, 'Overdue'],
		[{ daysUntilDue: 0 }, 'Due today'],
		[{ daysUntilDue: 1 }, 'Due tomorrow'],
		[{ daysUntilDue: undefined, dueAt: 'not a date' }, 'not a date'],
		[
			{ daysUntilDue: 'x', dueAt: '2026-01-02T00:00:00Z' },
			new Date('2026-01-02T00:00:00Z').toLocaleDateString(),
		],
	])('words the due date of %p', async (fields, label) => {
		const wrapper = await pageWith({ uuid: 'x', dueAt: '2026-01-01', ...fields })
		expect(wrapper.vm.dueLabel).toBe(label)
	})

	it('words an unassigned task and a subject without a route', async () => {
		const wrapper = await pageWith({ uuid: 'x', subject: { uuid: 'obj-9' } })

		expect(wrapper.vm.assigneeLabel).toBe('Unassigned, open for claiming')
		expect(wrapper.vm.subjectTitle).toBe('obj-9')
		expect(wrapper.vm.subjectRoute).toBeNull()
		expect(wrapper.find('[data-testid="task-subject-link"]').exists()).toBe(
			false,
		)
		expect(wrapper.vm.formatDate('')).toBe('')
	})
})

describe('FlowTaskDetail verbs', () => {
	it('offers claim on a pooled task and reloads after claiming', async () => {
		const wrapper = await pageWith({ uuid: 'task-2', assignee: null })
		axios.post.mockResolvedValue({})

		expect(wrapper.find('[data-testid="task-complete"]').exists()).toBe(false)
		await wrapper.find('[data-testid="task-claim"]').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks/task-2/claim',
			{},
		)
		expect(taskReads()).toHaveLength(2)
	})

	it('offers one complete button per declared outcome to the assignee', async () => {
		const wrapper = await pageWith(TASK)
		axios.post.mockResolvedValue({})
		const buttons = wrapper.findAll('[data-testid="task-complete"]')

		expect(wrapper.find('[data-testid="task-claim"]').exists()).toBe(false)
		expect(buttons.map((b) => b.text())).toEqual(['Complete: Approve', 'Reject'])
		await buttons[0].trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks/task-1/complete',
			{ outcome: 'approve' },
		)
	})

	it('offers the outcomes a flow step stored in the task metadata', async () => {
		// A flow step's task carries its offered outcomes in metadata, the
		// list the server checks a completion against; a lone "Complete"
		// would post `done`, which the server refuses for such a task.
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			metadata: { outcomes: ['approved', 'rejected'] },
		})
		axios.post.mockResolvedValue({})
		const buttons = wrapper.findAll('[data-testid="task-complete"]')

		expect(buttons.map((b) => b.text())).toEqual(['Approve', 'Reject'])
		await buttons[0].trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks/task-1/complete',
			{ outcome: 'approved' },
		)
	})

	it('falls back to the default outcome', async () => {
		const wrapper = await pageWith({ uuid: 'x', assignee: 'alice' })
		expect(
			wrapper.findAll('[data-testid="task-complete"]').map((b) => b.text()),
		).toEqual(['Complete'])
	})

	it('follows the server on a task assigned to a group the viewer is in', async () => {
		getCurrentUser.mockReturnValue({ uid: 'jamal' })
		const member = await pageWith({
			uuid: 'g',
			assignee: 'group:vergunningen',
			can: ['complete', 'delegate'],
		})
		expect(
			member.findAll('[data-testid="task-complete"]').map((b) => b.text()),
		).toEqual(['Complete'])
		expect(member.find('[data-testid="task-claim"]').exists()).toBe(false)

		const outsider = await pageWith({
			uuid: 'g',
			assignee: 'group:vergunningen',
			can: [],
		})
		expect(outsider.find('.taskActions').exists()).toBe(false)

		const pooled = await pageWith({
			uuid: 'p',
			assignee: 'alice',
			can: ['claim'],
		})
		expect(pooled.find('[data-testid="task-claim"]').exists()).toBe(true)
		expect(pooled.find('[data-testid="task-complete"]').exists()).toBe(false)

		const done = await pageWith({
			uuid: 'd',
			assignee: 'group:vergunningen',
			can: ['complete'],
			isTerminal: true,
		})
		expect(done.find('.taskActions').exists()).toBe(false)
		getCurrentUser.mockReturnValue({ uid: 'alice' })
	})

	it('offers nothing to a watcher or on a terminal task', async () => {
		getCurrentUser.mockReturnValue(null)
		const watcher = await pageWith(TASK)
		expect(watcher.find('.taskActions').exists()).toBe(false)
		expect(watcher.vm.completeOutcomes).toEqual([])

		getCurrentUser.mockReturnValue({ uid: 'alice' })
		const terminal = await pageWith({ ...TASK, isTerminal: true })
		expect(terminal.find('.taskActions').exists()).toBe(false)
	})

	it.each([
		[
			'the server wording',
			{ response: { data: { error: 'Already claimed' } } },
			'Already claimed',
		],
		[
			'the generic wording',
			new Error('network'),
			'The task refused that action',
		],
	])('shows %s when a verb is refused', async (label, error, message) => {
		const wrapper = await pageWith({ uuid: 'x', assignee: null })
		axios.post.mockRejectedValue(error)

		await wrapper.vm.claim()

		expect(showError).toHaveBeenCalledWith(message)
		expect(wrapper.vm.acting).toBe(false)
	})

	it('posts nothing without a task uuid', async () => {
		const wrapper = await pageWith({ title: 'No id' })
		await wrapper.vm.complete('done')

		expect(axios.post).not.toHaveBeenCalled()
	})

	it('derives outcome ids from every entry shape', async () => {
		const wrapper = await pageWith({ uuid: 'x' })

		expect(wrapper.vm.outcomeId({ value: 'v' })).toBe('v')
		expect(wrapper.vm.outcomeId({ label: 'l' })).toBe('l')
		expect(wrapper.vm.outcomeId({})).toBe('')
		expect(wrapper.vm.outcomeId(null)).toBe('')
		expect(wrapper.vm.completeLabel({ id: 'done' })).toBe('Complete')
	})

	it('takes the first outcome field that is set, an empty id included', async () => {
		const wrapper = await pageWith({ uuid: 'x' })

		expect(wrapper.vm.outcomeId({ id: null, value: 'v', label: 'l' })).toBe('v')
		expect(wrapper.vm.outcomeId({ id: '', value: 'v' })).toBe('')
		expect(wrapper.vm.outcomeId({ id: 0, label: 'l' })).toBe('0')
		expect(wrapper.vm.outcomeId('approved')).toBe('approved')
		expect(wrapper.vm.outcomeId(undefined)).toBe('')
	})

	it('offers complete to the assignee by uid only when the row says nothing', async () => {
		const mine = await pageWith({ uuid: 'x', assignee: 'alice' })
		expect(mine.vm.canComplete).toBe(true)

		const theirs = await pageWith({ uuid: 'x', assignee: 'bob' })
		expect(theirs.vm.canComplete).toBe(false)

		getCurrentUser.mockReturnValue(null)
		const anonymous = await pageWith({ uuid: 'x', assignee: '' })
		expect(anonymous.vm.canComplete).toBe(false)

		const allowed = await pageWith({
			uuid: 'x',
			assignee: 'bob',
			can: ['complete'],
		})
		expect(allowed.vm.canComplete).toBe(true)
	})

	it('sends nothing without a task uuid', async () => {
		const wrapper = await pageWith({ uuid: 'x' })
		wrapper.vm.task = { ...wrapper.vm.task, uuid: '' }
		axios.post.mockClear()
		axios.patch.mockClear()

		await wrapper.vm.postVerb('claim', {})
		await wrapper.vm.checkItem({ id: 'a' }, true)

		expect(axios.post).not.toHaveBeenCalled()
		expect(axios.patch).not.toHaveBeenCalled()
		expect(wrapper.vm.acting).toBe(false)
	})

	it('labels well-known outcome keys with a translated action, never the raw key', async () => {
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			metadata: { outcomes: ['advised', 'returned', 'completed'] },
		})
		const buttons = wrapper.findAll('[data-testid="task-complete"]')

		expect(buttons.map((b) => b.text())).toEqual([
			'Give advice',
			'Send back',
			'Complete',
		])
		expect(wrapper.vm.completeLabel('advise')).toBe('Give advice')
		expect(wrapper.vm.completeLabel('declined')).toBe('Reject')
	})

	it('prefers a declared label, and words an unknown key', async () => {
		const wrapper = await pageWith({ uuid: 'x' })

		expect(
			wrapper.vm.completeLabel({ id: 'advised', label: 'Positief advies' }),
		).toBe('Complete: Positief advies')
		expect(wrapper.vm.completeLabel('needs_more_info')).toBe(
			'Complete: Needs more info',
		)
		expect(wrapper.vm.completeLabel('constructor')).toBe('Complete: Constructor')
	})

	it('words a recorded outcome: translated when well known, else the key as words', async () => {
		const wrapper = await pageWith({ uuid: 'x' })

		expect(wrapper.vm.outcomeLabel('advised')).toBe('Advised')
		expect(wrapper.vm.outcomeLabel('returned')).toBe('Returned')
		expect(wrapper.vm.outcomeLabel('denied')).toBe('Rejected')
		expect(wrapper.vm.outcomeLabel('done')).toBe('Completed')
		expect(wrapper.vm.outcomeLabel('sent-to-legal')).toBe('Sent to legal')
	})
})

describe('FlowTaskDetail comment', () => {
	it('holds a rejecting outcome until a comment is written, then sends it', async () => {
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			metadata: { outcomes: ['approved', 'rejected'] },
		})
		axios.post.mockResolvedValue({})
		const buttons = () => wrapper.findAll('[data-testid="task-complete"]')

		expect(wrapper.find('[data-testid="task-comment"]').exists()).toBe(true)
		expect(wrapper.vm.commentHint).toBe(
			'A comment is required to reject or return the task.',
		)
		expect(buttons()[0].attributes('disabled')).toBeUndefined()
		expect(buttons()[1].attributes('disabled')).toBeDefined()

		wrapper.vm.comment = '  The attachment is missing.  '
		await flushPromises()
		expect(buttons()[1].attributes('disabled')).toBeUndefined()
		await buttons()[1].trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks/task-1/complete',
			{
				outcome: 'rejected',
				comment: 'The attachment is missing.',
			},
		)
	})

	it.each(['Returned', ' declined ', { id: 'denied', label: 'Deny' }])(
		'treats %p as rejecting',
		async (outcome) => {
			const wrapper = await pageWith({ uuid: 'x' })
			expect(wrapper.vm.isRejecting(outcome)).toBe(true)
			expect(wrapper.vm.needsComment(outcome)).toBe(true)
			expect(wrapper.vm.needsComment('approved')).toBe(false)
		},
	)

	it('shows no hint and no field when nothing can be completed', async () => {
		const plain = await pageWith({ uuid: 'x', assignee: 'alice' })
		expect(plain.vm.commentHint).toBe('')

		getCurrentUser.mockReturnValue(null)
		const watcher = await pageWith(TASK)
		expect(watcher.find('[data-testid="task-comment"]').exists()).toBe(false)
	})

	it('forgets the comment when the route moves to another task', async () => {
		const wrapper = await pageWith(TASK)
		wrapper.vm.comment = 'draft'
		wrapper.vm.$options.watch['$route.params.uuid'].call(wrapper.vm)
		await flushPromises()

		expect(wrapper.vm.comment).toBe('')
	})
})

describe('FlowTaskDetail form and checklist', () => {
	const FORM = {
		kind: 'fields',
		state: 'ready',
		fields: [
			{ field: 'motivatie', required: true, order: 0, renderable: true },
			{ field: 'bedrag', required: false, order: 1, renderable: true },
		],
	}

	it('renders the declared form and sends the typed values as data with the outcome', async () => {
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			form: FORM,
		})
		axios.post.mockResolvedValue({})
		const fields = wrapper.findComponent({ name: 'CnTaskFormFields' })

		expect(fields.props('form')).toEqual(FORM)
		fields.vm.$emit('answer', { field: 'motivatie', value: 'Omdat het moet' })
		await wrapper.find('[data-testid="task-complete"]').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks/task-1/complete',
			{
				outcome: 'done',
				data: { motivatie: 'Omdat het moet' },
			},
		)
		expect(wrapper.vm.formValues).toEqual({})
	})

	it('sends no data for a task without a form', async () => {
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			form: null,
		})
		axios.post.mockResolvedValue({})
		expect(wrapper.find('[data-testid="task-form"]').exists()).toBe(false)
		await wrapper.find('[data-testid="task-complete"]').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks/task-1/complete',
			{ outcome: 'done' },
		)
	})

	it('flags the fields a refusal names and keeps what was typed', async () => {
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			form: FORM,
		})
		const refusal = 'Missing required input: motivatie.'
		axios.post.mockRejectedValue({
			response: {
				status: 400,
				data: { error: refusal, fields: ['motivatie'], kind: 'missing' },
			},
		})
		wrapper
			.findComponent({ name: 'CnTaskFormFields' })
			.vm.$emit('answer', { field: 'bedrag', value: '12' })
		await wrapper.find('[data-testid="task-complete"]').trigger('click')
		await flushPromises()

		expect(showError).toHaveBeenCalledWith(refusal)
		expect(wrapper.find('[data-testid="task-form-refusal"]').text()).toBe(
			refusal,
		)
		const row = (field) => wrapper.find(`[data-field="${field}"]`)
		expect(row('motivatie').attributes('data-error')).toBe(refusal)
		expect(row('bedrag').attributes('data-error')).toBe('')
		expect(row('bedrag').attributes('data-value')).toBe('12')

		// Typing in the flagged field clears its flag.
		wrapper
			.findComponent({ name: 'CnTaskFormFields' })
			.vm.$emit('answer', { field: 'motivatie', value: 'Nu wel' })
		await flushPromises()
		expect(row('motivatie').attributes('data-error')).toBe('')
	})

	it('hides the form on a terminal task', async () => {
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			isTerminal: true,
			form: FORM,
		})
		expect(wrapper.find('[data-testid="task-form"]').exists()).toBe(false)
	})

	it('checks a checklist item through the task verb, never as a form value', async () => {
		const checklist = [
			{ id: 'id-checked', label: 'Identiteit gecontroleerd', checked: false },
		]
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			form: FORM,
			requireChecklist: true,
			checklist,
		})
		axios.patch.mockResolvedValue({
			data: { checklist: [{ ...checklist[0], checked: true }] },
		})

		expect(wrapper.find('[data-testid="task-checklist"]').text()).toContain(
			'Check every item before you complete the task.',
		)
		await wrapper
			.find('[data-testid="task-checklist-item"] input')
			.trigger('click')
		await flushPromises()

		expect(axios.patch).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks/task-1/checklist/id-checked',
			{ checked: true },
		)
		expect(
			wrapper
				.find('[data-testid="task-checklist-item"]')
				.attributes('data-checked'),
		).toBe('true')
		expect(wrapper.vm.formValues).toEqual({})
		// Only the item changes: nothing else is written, the subject least of all.
		expect(axios.patch).toHaveBeenCalledTimes(1)
		expect(axios.post).not.toHaveBeenCalled()
	})

	it('shows a refused check in the server words and leaves the item as it was', async () => {
		const checklist = [{ id: 'a', label: 'A', checked: false }]
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			checklist,
		})
		axios.patch.mockRejectedValue({ response: { data: { error: 'Not yours' } } })
		await wrapper
			.find('[data-testid="task-checklist-item"] input')
			.trigger('click')
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Not yours')
		expect(
			wrapper
				.find('[data-testid="task-checklist-item"]')
				.attributes('data-checked'),
		).toBe('false')
	})

	it('offers a watcher the checklist read-only', async () => {
		getCurrentUser.mockReturnValue({ uid: 'someone-else' })
		const wrapper = await pageWith({
			uuid: 'task-1',
			assignee: 'alice',
			checklist: [{ id: 'a', label: 'A', checked: true }],
		})
		expect(
			wrapper
				.find('[data-testid="task-checklist-item"]')
				.attributes('data-disabled'),
		).toBe('true')
	})
})
