/**
 * Composable that observes Mail app URL changes and extracts account/message IDs.
 *
 * Supports both hash-based routing (legacy Mail) and path-based routing (Mail 5.x+).
 *
 * @package
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { onBeforeUnmount, onMounted, ref } from 'vue'

const MAIL_REQUEST = { timeout: 10000 }

// The Mail routes the sidebar recognises, most specific first, and the ids each yields.
// Path routes carry no account id; it is resolved through Mail's API afterwards.
const MAIL_URL_ROUTES = [
	// Path-based routing with thread: /apps/mail/box/{filter?}/{boxId}/thread/{threadId}.
	// boxId is a numeric mailbox id, or 'priority'/'starred' for a unified box.
	[
		/\/apps\/mail\/box\/(?:[^/]+\/)?(\w+)\/thread\/(\d+)/,
		(match) => ({ accountId: null, mailboxId: numericId(match[1]), messageId: parseInt(match[2], 10) }),
	],
	// Path-based routing without thread: /apps/mail/box/{filter?}/{mailboxId}.
	[
		/\/apps\/mail\/box\/(?:[^/]+\/)?(\d+)\/?$/,
		(match) => ({ accountId: null, mailboxId: parseInt(match[1], 10), messageId: null }),
	],
	// Hash-based routing: #/accounts/{accountId}/folders/{folderName}/messages/{messageId}.
	[
		/\/accounts\/(\d+)\/folders\/[^/]+\/messages\/(\d+)/,
		(match) => ({
			accountId: parseInt(match[1], 10),
			mailboxId: null,
			messageId: parseInt(match[2], 10),
		}),
	],
	// Hash-based folder-only: #/accounts/{accountId}/folders/...
	[
		/\/accounts\/(\d+)\/folders\//,
		(match) => ({ accountId: parseInt(match[1], 10), mailboxId: null, messageId: null }),
	],
]

/**
 * A route segment as a number, or null when it is a name such as 'priority'.
 *
 * @param {string} segment The route segment
 * @return {number|null} The id
 */
function numericId(segment) {
	return /^\d+$/.test(segment) ? parseInt(segment, 10) : null
}

/**
 * Parse the Mail app URL to extract account, mailbox and message ids.
 *
 * Handles both routing modes:
 * - Path-based (Mail 5.x+): /apps/mail/box/priority/thread/6 or /apps/mail/box/2/thread/42
 * - Path-based (no message): /apps/mail/box/2
 * - Hash-based (legacy): #/accounts/1/folders/INBOX/messages/42
 * - Hash-based folder-only (no message): #/accounts/1/folders/INBOX
 *
 * A path-based URL never names the account, so its accountId is null.
 *
 * @param {string} url The full URL or hash string.
 * @return {{ accountId: number|null, mailboxId: number|null, messageId: number|null, sender: string|null }} Parsed IDs.
 */
export function parseMailUrl(url) {
	for (const [pattern, ids] of MAIL_URL_ROUTES) {
		const match = url ? url.match(pattern) : null
		if (match) {
			return { ...ids(match), sender: null }
		}
	}
	return { accountId: null, mailboxId: null, messageId: null, sender: null }
}

// Mailbox id to account id for the current user, read from Mail once per page.
let mailboxAccounts = null

/**
 * Read every mailbox of the user's Mail accounts, keyed to its account.
 *
 * @return {Promise<Map<number, number>>} Mailbox id to account id
 */
async function loadMailboxAccounts() {
	const { data: accounts } = await axios.get(generateUrl('/apps/mail/api/accounts'), MAIL_REQUEST)
	const map = new Map()
	await Promise.all((accounts || []).map(async (account) => {
		const { data } = await axios.get(generateUrl('/apps/mail/api/mailboxes'), {
			...MAIL_REQUEST,
			params: { accountId: account.accountId },
		})
		for (const mailbox of data?.mailboxes || []) {
			map.set(mailbox.databaseId, mailbox.accountId ?? account.accountId)
		}
	}))
	return map
}

/**
 * Find the Mail account a message or mailbox belongs to.
 *
 * The message's mailbox comes from Mail's message API; the mailbox list is
 * reloaded when it does not know that mailbox yet.
 *
 * @param {object} ids The ids from the URL
 * @param {number|null} ids.mailboxId Mailbox id, when the URL names one
 * @param {number|null} ids.messageId Mail's message id, when a message is open
 * @return {Promise<number|null>} The account id, or null when Mail does not know it
 */
export async function resolveAccountId({ mailboxId, messageId }) {
	let box = mailboxId
	if (messageId !== null) {
		const { data } = await axios.get(generateUrl('/apps/mail/api/messages/{id}', { id: messageId }), MAIL_REQUEST)
		box = data?.mailboxId ?? null
	}
	if (box === null) {
		return null
	}
	if (mailboxAccounts === null || !mailboxAccounts.has(box)) {
		mailboxAccounts = await loadMailboxAccounts()
	}
	return mailboxAccounts.get(box) ?? null
}

/**
 * Forget the cached mailbox to account map.
 */
export function resetMailboxAccounts() {
	mailboxAccounts = null
}

/**
 * Composable for observing Mail app URL changes.
 *
 * Uses a combination of hashchange, popstate, and polling to detect SPA
 * navigation in the Mail app (which uses Vue Router with history mode and
 * pushState — neither hashchange nor popstate fires for pushState).
 *
 * @param {object} options Options.
 * @param {number} [options.debounceMs] Debounce delay in milliseconds.
 * @param {(ids: object) => void} [options.onChange] Callback when accountId/messageId change.
 * @return {object} Reactive state with accountId, messageId, and isMessageView.
 */
export function useMailObserver(options = {}) {
	const debounceMs = options.debounceMs || 300
	const onChange = options.onChange || null

	const accountId = ref(null)
	const messageId = ref(null)
	const isMessageView = ref(false)

	let debounceTimer = null
	let lastUrl = ''
	let urlPollInterval = null
	let generation = 0

	/**
	 *
	 */
	function checkUrlChange() {
		const currentUrl = window.location.href

		if (currentUrl === lastUrl) {
			return
		}

		lastUrl = currentUrl

		if (debounceTimer) {
			clearTimeout(debounceTimer)
		}

		debounceTimer = setTimeout(() => applyUrl(currentUrl, true), debounceMs)
	}

	/**
	 * Read the ids from a URL and publish them once the account is known.
	 *
	 * Account and message ids are set together, so a tab never loads a message
	 * under a missing or stale account. A navigation that lands while the
	 * account is being resolved supersedes the pending one.
	 *
	 * @param {string} currentUrl The full URL
	 * @param {boolean} notify Whether to call onChange when the ids change
	 * @return {Promise<void>}
	 */
	async function applyUrl(currentUrl, notify) {
		const run = ++generation
		// Prefer hash for legacy Mail, fall back to full URL for path routing.
		const parsed = parseMailUrl(window.location.hash || currentUrl)
		if (parsed.accountId === null && (parsed.mailboxId !== null || parsed.messageId !== null)) {
			parsed.accountId = await resolveAccountId(parsed).catch(() => null)
			if (run !== generation) {
				return
			}
		}

		const changed =
			parsed.accountId !== accountId.value
			|| parsed.messageId !== messageId.value

		accountId.value = parsed.accountId
		messageId.value = parsed.messageId
		isMessageView.value = parsed.messageId !== null

		if (notify && changed && onChange) {
			onChange(parsed)
		}
	}

	onMounted(() => {
		lastUrl = window.location.href
		applyUrl(lastUrl, false)

		// Listen for hash changes (legacy routing).
		window.addEventListener('hashchange', checkUrlChange)

		// Listen for popstate (browser back/forward).
		window.addEventListener('popstate', checkUrlChange)

		// Poll for URL changes (catches Vue Router pushState which doesn't fire events).
		// This is the most reliable way to detect SPA navigation.
		urlPollInterval = setInterval(checkUrlChange, 500)
	})

	onBeforeUnmount(() => {
		generation++
		window.removeEventListener('hashchange', checkUrlChange)
		window.removeEventListener('popstate', checkUrlChange)
		if (urlPollInterval) {
			clearInterval(urlPollInterval)
		}
		if (debounceTimer) {
			clearTimeout(debounceTimer)
		}
	})

	return {
		accountId,
		messageId,
		isMessageView,
	}
}
