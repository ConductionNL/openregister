/*!
 * The encrypted backup and restore dialog: the lost-key warning must be confirmed
 * before an encrypted backup starts, the passphrase rules, what is sent, and that
 * the passphrase is dropped once the job is queued.
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { mount } from '@vue/test-utils'
import InstanceBackup from './InstanceBackup.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		vars ? text.replace('{error}', vars.error) : text,
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))
jest.mock('@nextcloud/vue', () => mockLibrary())
jest.mock('vue', () => ({ ...jest.requireActual('vue'), ...mockLibrary() }))
jest.mock('../../store/store.js', () => ({
	navigationStore: { modal: 'instanceBackup', setModal: jest.fn() },
}))

const { navigationStore } = jest.requireMock('../../store/store.js')

/**
 * Stand-ins for the library components the dialog uses.
 *
 * @return {object} The components
 */
function mockLibrary() {
	const { h } = jest.requireActual('vue')
	const slotted = (name, tag) => ({
		name,
		inheritAttrs: false,
		render() {
			return h(tag, this.$attrs, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	})
	return {
		NcDialog: slotted('NcDialog', 'x-dialog'),
		NcNoteCard: slotted('NcNoteCard', 'x-note'),
		NcLoadingIcon: slotted('NcLoadingIcon', 'x-loading'),
		NcButton: slotted('NcButton', 'button'),
		NcCheckboxRadioSwitch: slotted('NcCheckboxRadioSwitch', 'x-switch'),
		NcPasswordField: slotted('NcPasswordField', 'x-password'),
		NcSelect: slotted('NcSelect', 'x-select'),
	}
}

/**
 * Mount the dialog.
 *
 * @param {boolean} restore Whether it restores
 * @return {Promise<object>} The wrapper
 */
async function dialog(restore = false) {
	axios.get.mockResolvedValue({
		data: { results: [{ id: 'key-1', fingerprint: 'abcd1234abcd1234' }] },
	})
	const wrapper = mount(InstanceBackup, { props: { restore } })
	await Promise.resolve()
	return wrapper
}

beforeEach(() => {
	jest.useFakeTimers()
	axios.get.mockReset()
	axios.post.mockReset()
	navigationStore.setModal.mockReset()
})

afterEach(() => {
	jest.useRealTimers()
})

describe('InstanceBackup', () => {
	it('starts an encrypted backup only after the lost-key warning is confirmed', async () => {
		const wrapper = await dialog()
		wrapper.vm.passphrase = 'correct horse battery staple'
		wrapper.vm.repeat = 'correct horse battery staple'
		expect(wrapper.vm.canStart).toBe(false)

		await wrapper.vm.start()
		expect(axios.post).not.toHaveBeenCalled()

		wrapper.vm.understood = true
		expect(wrapper.vm.canStart).toBe(true)
		axios.post.mockResolvedValue({ data: { id: 4, state: 'running' } })
		axios.get.mockResolvedValue({ data: { id: 4, state: 'running' } })
		await wrapper.vm.start()

		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/instance-sets',
			{
				encryption: {
					mode: 'passphrase',
					passphrase: 'correct horse battery staple',
				},
			},
		)
		expect(wrapper.vm.passphrase).toBe('')
		expect(wrapper.vm.repeat).toBe('')
	})

	it('asks for at least 12 characters and two matching passphrases', async () => {
		const wrapper = await dialog()
		wrapper.vm.understood = true
		wrapper.vm.passphrase = 'too short'
		wrapper.vm.repeat = 'too short'
		expect(wrapper.vm.canStart).toBe(false)
		expect(wrapper.vm.passphraseHint).toContain('12 characters')

		wrapper.vm.passphrase = 'correct horse battery staple'
		wrapper.vm.repeat = 'correct horse battery stapler'
		expect(wrapper.vm.canStart).toBe(false)

		wrapper.vm.repeat = 'correct horse battery staple'
		expect(wrapper.vm.canStart).toBe(true)
		expect(wrapper.vm.passphraseHint).toBe('')
	})

	it('sends an export key by id and offers the download when the job completes', async () => {
		const wrapper = await dialog()
		wrapper.vm.useKey = true
		wrapper.vm.keyId = 'key-1'
		wrapper.vm.understood = true
		axios.post.mockResolvedValue({ data: { id: 5, state: 'running' } })
		axios.get.mockResolvedValue({ data: { id: 5, state: 'completed' } })

		await wrapper.vm.start()
		await Promise.resolve()

		expect(axios.post.mock.calls[0][1]).toEqual({
			encryption: { mode: 'key', keyId: 'key-1' },
		})
		expect(wrapper.vm.downloadUrl).toBe(
			'/index.php/apps/openregister/api/instance-sets/5',
		)
	})

	it('restores a file with its passphrase and names a failed job', async () => {
		const wrapper = await dialog(true)
		wrapper.vm.passphrase = 'correct horse battery staple'
		expect(wrapper.vm.canStart).toBe(false)

		wrapper.vm.file = new File(['x'], 'backup.orsetenc')
		expect(wrapper.vm.canStart).toBe(true)
		axios.post.mockResolvedValue({ data: { id: 6, state: 'running' } })
		axios.get.mockResolvedValue({
			data: {
				id: 6,
				state: 'failed',
				report: { error: 'This file was changed or the key is wrong.' },
			},
		})

		await wrapper.vm.start()
		await Promise.resolve()

		const [url, form] = axios.post.mock.calls[0]
		expect(url).toBe('/index.php/apps/openregister/api/instance-sets/load')
		expect(JSON.parse(form.get('encryption'))).toEqual({
			mode: 'passphrase',
			passphrase: 'correct horse battery staple',
		})
		expect(wrapper.vm.errorMessage).toContain(
			'This file was changed or the key is wrong.',
		)
	})

	it('names a refused start and is no longer busy', async () => {
		const wrapper = await dialog()
		wrapper.vm.passphrase = 'correct horse battery staple'
		wrapper.vm.repeat = 'correct horse battery staple'
		wrapper.vm.understood = true
		axios.post.mockRejectedValue({
			message: 'Network Error',
			response: { data: { error: 'No space left.' } },
		})

		await wrapper.vm.start()

		expect(wrapper.vm.errorMessage).toContain('No space left.')
		expect(wrapper.vm.busy).toBe(false)
		expect(wrapper.vm.job).toBeNull()
		expect(wrapper.vm.passphrase).toBe('correct horse battery staple')
	})

	it('keeps asking while the job runs, through a missed answer, and says a restore is done', async () => {
		const wrapper = await dialog(true)
		wrapper.vm.passphrase = 'correct horse battery staple'
		wrapper.vm.file = new File(['x'], 'backup.orsetenc')
		axios.post.mockResolvedValue({ data: { id: 7, state: 'queued' } })
		axios.get
			.mockRejectedValueOnce(new Error('timeout'))
			.mockResolvedValueOnce({ data: { id: 7, state: 'running' } })
			.mockResolvedValueOnce({ data: { id: 7, state: 'completed' } })

		await wrapper.vm.start()
		await Promise.resolve()
		expect(wrapper.vm.finished).toBe(false)
		expect(wrapper.vm.job.state).toBe('queued')

		await jest.advanceTimersByTimeAsync(2000)
		expect(wrapper.vm.finished).toBe(false)
		expect(wrapper.vm.job.state).toBe('running')

		await jest.advanceTimersByTimeAsync(2000)
		expect(wrapper.vm.finished).toBe(true)
		expect(wrapper.vm.doneMessage).toBe('The backup is restored.')
		expect(wrapper.vm.downloadUrl).toBe('')
		expect(axios.get).toHaveBeenLastCalledWith(
			'/index.php/apps/openregister/api/bulk-jobs/7',
		)
	})

	it('closes through the navigation store', async () => {
		const wrapper = await dialog()
		wrapper.vm.close()
		expect(navigationStore.setModal).toHaveBeenCalledWith(null)
	})
})
