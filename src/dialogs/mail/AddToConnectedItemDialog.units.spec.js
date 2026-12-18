/**
 * The dialog's defaults per kind of item and its people search edges: the
 * form and pickers it opens with, what a kind starts loading, and what the
 * search keeps when the query is short or the request fails.
 *
 * @spec exclude Unit test of client-side defaults of the add-to-item dialog.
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
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('vue-material-design-icons/EmailOutline.vue', () => ({}))

const { findPeople, loadLists } = AddToConnectedItemDialog.methods
const kindHandler = AddToConnectedItemDialog.watch.kind.handler

beforeEach(() => {
	axios.get.mockReset()
})

describe('AddToConnectedItemDialog data', () => {
	it('opens with an empty form and empty pickers', () => {
		expect(AddToConnectedItemDialog.data()).toEqual({
			form: { text: '', title: '', due: '' },
			boards: [],
			stacks: [],
			board: null,
			stack: null,
			loadingBoards: false,
			assignee: null,
			people: [],
			searchingPeople: false,
			lists: [],
			list: null,
			loadingLists: false,
			saving: false,
		})
	})
})

describe('AddToConnectedItemDialog kind watcher', () => {
	/**
	 * A stand-in component with the starters spied on.
	 *
	 * @return {object} The stand-in.
	 */
	function vmWith() {
		return {
			mail: { subject: 'Re: aanvraag' },
			loadBoards: jest.fn(),
			startTask: jest.fn(),
		}
	}

	it('titles a card after the mail and loads the boards', () => {
		const vm = vmWith()
		kindHandler.call(vm, 'card')
		expect(vm.form).toEqual({ text: '', title: 'Re: aanvraag', due: '' })
		expect(vm.loadBoards).toHaveBeenCalled()
		expect(vm.startTask).not.toHaveBeenCalled()
	})

	it('titles a task after the mail and starts it for the signed-in person', () => {
		const vm = vmWith()
		kindHandler.call(vm, 'task')
		expect(vm.form.title).toBe('Re: aanvraag')
		expect(vm.startTask).toHaveBeenCalled()
		expect(vm.loadBoards).not.toHaveBeenCalled()
	})

	it('leaves a note untitled and loads nothing', () => {
		const vm = vmWith()
		kindHandler.call(vm, 'note')
		expect(vm.form.title).toBe('')
		expect(vm.loadBoards).not.toHaveBeenCalled()
		expect(vm.startTask).not.toHaveBeenCalled()
	})

	it('leaves the title empty for a mail without a subject, and for no kind', () => {
		const vm = { mail: {}, loadBoards: jest.fn(), startTask: jest.fn() }
		kindHandler.call(vm, 'card')
		expect(vm.form.title).toBe('')
		kindHandler.call(vm, null)
		expect(vm.form.title).toBe('')
	})
})

describe('AddToConnectedItemDialog people search', () => {
	it('does not search for fewer than two characters, keeping the signed-in person when they match', async () => {
		const vm = {}
		await findPeople.call(vm, ' r ')
		expect(vm.people.map((p) => p.id)).toEqual(['ruben'])
		await findPeople.call(vm, 'x')
		expect(vm.people).toEqual([])
		expect(axios.get).not.toHaveBeenCalled()
	})

	it('keeps only the signed-in person when the search fails', async () => {
		axios.get.mockRejectedValue(new Error('offline'))
		const vm = {}
		await findPeople.call(vm, 'Ruben')
		expect(vm.people.map((p) => p.id)).toEqual(['ruben'])
		expect(vm.searchingPeople).toBe(false)
	})

	it('names a found person by their id when they have no label', async () => {
		axios.get.mockResolvedValue({
			data: { ocs: { data: [{ id: 'joost' }, { label: 'no id' }] } },
		})
		const vm = {}
		await findPeople.call(vm, 'jo')
		expect(vm.people).toEqual([
			{
				id: 'joost',
				user: 'joost',
				displayName: 'joost',
				subname: '',
				label: 'joost',
			},
		])
	})
})

describe('AddToConnectedItemDialog task lists', () => {
	it('empties the lists when they cannot be read', async () => {
		axios.get.mockRejectedValue(new Error('offline'))
		const vm = { assignee: { id: 'annemiek' }, lists: [{ id: 1 }] }
		await loadLists.call(vm, 'annemiek')
		expect(vm.lists).toEqual([])
		expect(vm.loadingLists).toBe(false)
	})

	it('treats a body that is not a list as no lists', async () => {
		axios.get.mockResolvedValue({ data: { error: 'nope' } })
		const vm = { assignee: { id: 'ruben' } }
		await loadLists.call(vm, 'ruben')
		expect(vm.lists).toEqual([])
		expect(vm.list).toBeNull()
	})
})
