/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mail sidebar entry: mount once, onto the body, only on a Mail page, and
 * load nothing of the app before a message is open.
 *
 * @spec exclude Unit test of the client-side mail sidebar entry point.
 */

const mockMount = jest.fn()
const mockMixin = jest.fn()
const mockCreateApp = jest.fn(() => ({ mixin: mockMixin, mount: mockMount }))
jest.mock('vue', () => ({ createApp: (...a) => mockCreateApp(...a) }))
jest.mock('./mail-sidebar/MailSidebar.vue', () => ({ name: 'MailSidebar' }))
jest.mock('@nextcloud/l10n', () => ({
	translate: jest.fn(),
	translatePlural: jest.fn(),
}))
const mockEnsure = jest.fn()
jest.mock('./integrations/bootstrap.js', () => ({
	ensureIntegrationRegistry: () => mockEnsure(),
}))
const mockRegister = jest.fn()
jest.mock('./services/libraryTranslations.js', () => ({
	registerLibraryTranslations: () => mockRegister(),
}))

/**
 * Load the entry afresh.
 *
 * @return {void}
 */
function load() {
	jest.isolateModules(() => {
		require('./mail-sidebar.js')
	})
}

/**
 * Mark the page as the Mail app.
 *
 * @return {void}
 */
function mailPage() {
	const marker = document.createElement('input')
	marker.id = 'initial-state-mail-accounts'
	document.body.appendChild(marker)
}

/**
 * Point the page at a Mail URL.
 *
 * @param {string} path The path
 * @return {void}
 */
function goTo(path) {
	window.history.pushState({}, '', path)
}

/**
 * Let the lazily loaded sidebar chunk resolve.
 *
 * @return {Promise<void>}
 */
async function settle() {
	for (let i = 0; i < 10; i++) {
		await Promise.resolve()
	}
}

beforeEach(() => {
	jest.clearAllMocks()
	jest.useFakeTimers()
	document.body.innerHTML = ''
	goTo('/index.php/apps/mail/box/2/thread/42')
})
afterEach(() => {
	jest.useRealTimers()
})

describe('mail-sidebar entry', () => {
	it('registers translations and the integration registry, then mounts on a Mail page', async () => {
		mailPage()
		load()
		await settle()
		expect(mockRegister).toHaveBeenCalledTimes(1)
		expect(mockEnsure).toHaveBeenCalledTimes(1)
		expect(mockCreateApp).toHaveBeenCalledWith({ name: 'MailSidebar' })
		const host = document.getElementById('openregister-mail-sidebar')
		expect(host.parentNode).toBe(document.body)
		expect(mockMount).toHaveBeenCalledWith(host)
		expect(Object.keys(mockMixin.mock.calls[0][0].methods)).toEqual(['t', 'n'])
	})

	it('says it mounted, on the body, once the Mail page is there', async () => {
		const info = jest.spyOn(console, 'info').mockImplementation(() => {})
		mailPage()
		load()
		await settle()
		expect(document.body.lastElementChild.id).toBe('openregister-mail-sidebar')
		expect(info).toHaveBeenCalledWith(
			'[OpenRegister] Mail sidebar mounted successfully',
		)
		info.mockRestore()
	})

	it('leaves an existing sidebar alone and says it is already mounted', () => {
		const debug = jest.spyOn(console, 'debug').mockImplementation(() => {})
		mailPage()
		const existing = document.createElement('div')
		existing.id = 'openregister-mail-sidebar'
		existing.textContent = 'kept'
		document.body.appendChild(existing)
		load()
		expect(mockCreateApp).not.toHaveBeenCalled()
		expect(document.getElementById('openregister-mail-sidebar')).toBe(existing)
		expect(existing.textContent).toBe('kept')
		expect(debug).toHaveBeenCalledWith('[OpenRegister] Sidebar already mounted')
		debug.mockRestore()
	})

	it('stops after 30 attempts on a page that is not Mail and says so', () => {
		const debug = jest.spyOn(console, 'debug').mockImplementation(() => {})
		load()
		jest.advanceTimersByTime(28000)
		expect(debug).not.toHaveBeenCalled()
		jest.advanceTimersByTime(1000)
		expect(debug).toHaveBeenCalledWith(
			'[OpenRegister] Not a Mail page, skipping sidebar injection',
		)
		expect(jest.getTimerCount()).toBe(0)
		expect(mockCreateApp).not.toHaveBeenCalled()
		debug.mockRestore()
	})

	it('does not mount a second sidebar', () => {
		mailPage()
		const existing = document.createElement('div')
		existing.id = 'openregister-mail-sidebar'
		document.body.appendChild(existing)
		load()
		expect(mockCreateApp).not.toHaveBeenCalled()
	})

	it('retries every second until the Mail page appears, and loads nothing of the app before', async () => {
		load()
		expect(mockCreateApp).not.toHaveBeenCalled()
		jest.advanceTimersByTime(1000)
		await settle()
		expect(mockCreateApp).not.toHaveBeenCalled()
		expect(mockRegister).not.toHaveBeenCalled()
		expect(mockEnsure).not.toHaveBeenCalled()
		mailPage()
		jest.advanceTimersByTime(1000)
		await settle()
		expect(mockCreateApp).toHaveBeenCalledTimes(1)
	})

	it('gives up after 30 attempts', () => {
		load()
		jest.advanceTimersByTime(29000)
		expect(jest.getTimerCount()).toBe(0)
		mailPage()
		jest.advanceTimersByTime(5000)
		expect(mockCreateApp).not.toHaveBeenCalled()
	})

	it('logs a failed mount instead of throwing, and leaves no empty host', async () => {
		mailPage()
		const error = jest.spyOn(console, 'error').mockImplementation(() => {})
		mockMount.mockImplementationOnce(() => {
			throw new Error('boom')
		})
		load()
		await settle()
		expect(error).toHaveBeenCalledWith(
			'[OpenRegister] Mail sidebar mount failed:',
			expect.any(Error),
		)
		expect(document.getElementById('openregister-mail-sidebar')).toBeNull()
	})

	it('loads nothing of the app on a mailbox list until a message opens', async () => {
		goTo('/index.php/apps/mail/box/2')
		mailPage()
		load()
		jest.advanceTimersByTime(2000)
		await settle()
		expect(mockCreateApp).not.toHaveBeenCalled()
		expect(mockRegister).not.toHaveBeenCalled()
		expect(mockEnsure).not.toHaveBeenCalled()
		expect(document.getElementById('openregister-mail-sidebar')).toBeNull()

		// Mail navigates with pushState, which fires no event: the poll sees it.
		goTo('/index.php/apps/mail/box/2/thread/7')
		jest.advanceTimersByTime(500)
		await settle()
		expect(mockCreateApp).toHaveBeenCalledTimes(1)
		expect(mockMount).toHaveBeenCalledWith(
			document.getElementById('openregister-mail-sidebar'),
		)

		// Mounted once: later navigation does not mount again, and the poll stopped.
		goTo('/index.php/apps/mail/box/2/thread/8')
		jest.advanceTimersByTime(5000)
		await settle()
		expect(mockCreateApp).toHaveBeenCalledTimes(1)
		expect(jest.getTimerCount()).toBe(0)
	})

	it('mounts on a hashchange to a legacy message URL', async () => {
		goTo('/index.php/apps/mail/#/accounts/1/folders/INBOX')
		mailPage()
		load()
		await settle()
		expect(mockCreateApp).not.toHaveBeenCalled()
		goTo('/index.php/apps/mail/#/accounts/1/folders/INBOX/messages/5')
		window.dispatchEvent(new HashChangeEvent('hashchange'))
		await settle()
		expect(mockCreateApp).toHaveBeenCalledTimes(1)
	})

	it('waits for DOMContentLoaded while the document is loading', async () => {
		mailPage()
		const state = jest
			.spyOn(document, 'readyState', 'get')
			.mockReturnValue('loading')
		load()
		expect(mockCreateApp).not.toHaveBeenCalled()
		state.mockRestore()
		document.dispatchEvent(new Event('DOMContentLoaded'))
		await settle()
		expect(mockCreateApp).toHaveBeenCalledTimes(1)
	})
})
