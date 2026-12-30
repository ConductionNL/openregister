/**
 * The task dialog's assignee and task list: the signed-in person and their
 * first list by default; another person's lists when they shared one with
 * write access, else the signed-in person's own lists.
 *
 * @spec exclude Unit test of client-side defaults of the task dialog.
 */
import axios from '@nextcloud/axios'
import AddToConnectedItemDialog from './AddToConnectedItemDialog.vue'

jest.mock('@nextcloud/axios', () => ({ get: jest.fn(), post: jest.fn() }))
jest.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => ({ uid: 'ruben', displayName: 'Ruben van der Linde' }),
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		path.replace(/\{(\w+)\}/g, (m, key) => params[key]),
	generateOcsUrl: (path) => '/ocs/v2.php/' + path,
}))
jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => (text === 'You' ? 'Jij' : text),
}))
jest.mock('vue-material-design-icons/EmailOutline.vue', () => ({}))

const { startTask, findPeople, loadLists } = AddToConnectedItemDialog.methods
const { request } = AddToConnectedItemDialog.computed

const LISTS = {
	ruben: [
		{ id: 1, uri: 'tasks', displayName: 'Taken', owner: 'ruben', shared: false },
	],
	annemiek: [
		{
			id: 10,
			uri: 'wdto_shared_by_annemiek',
			displayName: 'Wdto team',
			owner: 'annemiek',
			shared: true,
		},
	],
	joost: [],
}

beforeEach(() => {
	axios.get.mockReset()
	axios.get.mockImplementation((url, config) => {
		if (url.endsWith('/api/integrations/tasks/lists'))
			return Promise.resolve({ data: LISTS[config.params.user] })
		return Promise.resolve({
			data: {
				ocs: {
					data: [
						{ id: 'ruben', label: 'Ruben van der Linde' },
						{ id: 'annemiek', label: 'Annemiek Vos' },
					],
				},
			},
		})
	})
})

describe('AddToConnectedItemDialog task', () => {
	it('starts with the signed-in person, marked as them', () => {
		const vm = {}
		startTask.call(vm)
		expect(vm.assignee).toEqual(
			expect.objectContaining({
				id: 'ruben',
				user: 'ruben',
				displayName: 'Ruben van der Linde',
				subname: 'Jij',
			}),
		)
		expect(vm.people).toEqual([vm.assignee])
	})

	it('picks the first list of the person the task is for', async () => {
		const vm = { assignee: { id: 'annemiek' } }
		await loadLists.call(vm, 'annemiek')
		expect(vm.lists).toEqual(LISTS.annemiek)
		expect(vm.list.id).toBe(10)
	})

	it("falls back to the signed-in person's lists for someone who shared none", async () => {
		const vm = { assignee: { id: 'joost' } }
		await loadLists.call(vm, 'joost')
		expect(vm.list.id).toBe(1)
	})

	it('drops an answer for a person no longer picked', async () => {
		const vm = { assignee: { id: 'ruben' }, lists: [], list: null }
		await loadLists.call(vm, 'annemiek')
		expect(vm.list).toBeNull()
	})

	it('finds people by name and keeps the signed-in person out of the found ones', async () => {
		const vm = {}
		await findPeople.call(vm, 'Anne')
		expect(vm.people.map((p) => p.id)).toEqual(['annemiek'])
		expect(axios.get).toHaveBeenCalledWith(
			'/ocs/v2.php/core/autocomplete/get',
			expect.objectContaining({
				params: expect.objectContaining({ search: 'Anne' }),
			}),
		)
	})

	it('sends the picked person and list', () => {
		const vm = {
			kind: 'task',
			item: { id: 'u-1', register: 7, schemaId: 12 },
			form: { title: 'Bel terug', due: '' },
			board: null,
			stack: null,
			assignee: { id: 'annemiek' },
			list: { id: 10 },
			mail: {},
		}
		expect(request.call(vm).body).toEqual({
			summary: 'Bel terug',
			assignee: 'annemiek',
			calendarId: 10,
		})
	})
})

describe('AddToConnectedItemDialog save', () => {
	const { save } = AddToConnectedItemDialog.methods
	const { showError, showSuccess } = jest.requireMock('@nextcloud/dialogs')

	/**
	 * A dialog ready to add to an item.
	 *
	 * @param {object|null} request The computed request
	 * @return {object} The dialog
	 */
	function dialog(request = { url: '/add', body: { a: 1 } }) {
		return {
			request,
			name: 'Card 7',
			kind: 'card',
			saving: false,
			$emit: jest.fn(),
		}
	}

	beforeEach(() => {
		axios.post.mockReset()
		showError.mockReset()
		showSuccess.mockReset()
	})

	it('posts the request, reports it and tells the parent', async () => {
		axios.post.mockResolvedValue({})
		const vm = dialog()
		await save.call(vm)
		expect(axios.post).toHaveBeenCalledWith('/add', { a: 1 })
		expect(showSuccess).toHaveBeenCalledWith('Added to {title}')
		expect(vm.$emit).toHaveBeenCalledWith('added', 'card')
		expect(vm.saving).toBe(false)
	})

	it('reports a failure and does not tell the parent', async () => {
		axios.post.mockRejectedValue(new Error('no'))
		const vm = dialog()
		await save.call(vm)
		expect(showError).toHaveBeenCalledWith('Could not add to {title}')
		expect(vm.$emit).not.toHaveBeenCalled()
		expect(vm.saving).toBe(false)
	})

	it('does nothing without a request', async () => {
		const vm = dialog(null)
		await save.call(vm)
		expect(axios.post).not.toHaveBeenCalled()
	})
})
