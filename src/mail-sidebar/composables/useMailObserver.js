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
import { parseMailUrl } from '../mailUrl.js'

const MAIL_REQUEST = { timeout: 10000 }

export { parseMailUrl }

// Mailbox id to account id for the current user, read from Mail once per page.
let mailboxAccounts = null

/**
 * Read every mailbox of the user's Mail accounts, keyed to its account.
 *
 * @return {Promise<Map<number, number>>} Mailbox id to account id
 */
async function loadMailboxAccounts() {
	const { data: accounts } = await axios.get(
		generateUrl('/apps/mail/api/accounts'),
		MAIL_REQUEST,
	)
	const map = new Map()
	await Promise.all(
		(accounts || []).map(async (account) => {
			const { data } = await axios.get(
				generateUrl('/apps/mail/api/mailboxes'),
				{
					...MAIL_REQUEST,
					params: { accountId: account.accountId },
				},
			)
			for (const mailbox of data?.mailboxes || []) {
				map.set(mailbox.databaseId, mailbox.accountId ?? account.accountId)
			}
		}),
	)
	return map
}

/**
 * The mailbox a message sits in, as Mail's message API names it.
 *
 * @param {number} messageId Mail's message id
 * @return {Promise<number|null>} The mailbox id, or null when Mail does not name one
 */
async function mailboxOfMessage(messageId) {
	const { data } = await axios.get(
		generateUrl('/apps/mail/api/messages/{id}', { id: messageId }),
		MAIL_REQUEST,
	)
	return data?.mailboxId ?? null
}

/**
 * The account a mailbox belongs to; the mailbox list is reloaded when it does
 * not know that mailbox yet.
 *
 * @param {number} mailboxId The mailbox id
 * @return {Promise<number|null>} The account id, or null when Mail does not know it
 */
async function accountOfMailbox(mailboxId) {
	if (mailboxAccounts === null || !mailboxAccounts.has(mailboxId)) {
		mailboxAccounts = await loadMailboxAccounts()
	}
	return mailboxAccounts.get(mailboxId) ?? null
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
	const box = messageId === null ? mailboxId : await mailboxOfMessage(messageId)
	return box === null ? null : accountOfMailbox(box)
}

/**
 * Whether the account of parsed URL ids has to be asked from Mail: the URL
 * names a mailbox or message but no account.
 *
 * @param {object} parsed The ids parseMailUrl read
 * @return {boolean} True when the account is to be resolved
 */
function needsAccount(parsed) {
	return (
		parsed.accountId === null
		&& (parsed.mailboxId !== null || parsed.messageId !== null)
	)
}

/**
 * Forget the cached mailbox to account map.
 */
export function resetMailboxAccounts() {
	mailboxAccounts = null
}

/**
 * Follow the page URL, calling back once it has settled on a new value.
 *
 * Listens for hashchange (legacy routing) and popstate (browser back/forward),
 * and polls, since Vue Router's pushState fires neither: polling is the most
 * reliable way to see SPA navigation.
 *
 * @param {(url: string) => void} onUrl Called with the new URL, debounced
 * @param {number} debounceMs Debounce delay in milliseconds
 * @return {() => void} Stops following the URL
 */
function watchUrl(onUrl, debounceMs) {
	let debounceTimer = null
	let lastUrl = window.location.href

	/**
	 * Restart the debounce when the URL differs from the last one seen.
	 */
	function checkUrlChange() {
		const currentUrl = window.location.href
		if (currentUrl === lastUrl) {
			return
		}

		lastUrl = currentUrl
		clearTimeout(debounceTimer)
		debounceTimer = setTimeout(() => onUrl(currentUrl), debounceMs)
	}

	window.addEventListener('hashchange', checkUrlChange)
	window.addEventListener('popstate', checkUrlChange)
	const urlPollInterval = setInterval(checkUrlChange, 500)

	return () => {
		window.removeEventListener('hashchange', checkUrlChange)
		window.removeEventListener('popstate', checkUrlChange)
		clearInterval(urlPollInterval)
		clearTimeout(debounceTimer)
	}
}

/**
 * The reactive ids the observer publishes: the account, the message, and
 * whether a single message is open.
 *
 * @return {{accountId: import('vue').Ref<number|null>, messageId: import('vue').Ref<number|null>, isMessageView: import('vue').Ref<boolean>}}
 */
function createMailIds() {
	return {
		accountId: ref(null),
		messageId: ref(null),
		isMessageView: ref(false),
	}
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

	const ids = createMailIds()

	let stopWatching = null
	let generation = 0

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
		if (needsAccount(parsed)) {
			parsed.accountId = await resolveAccountId(parsed).catch(() => null)
			if (run !== generation) {
				return
			}
		}

		publish(parsed, notify)
	}

	/**
	 * Set the account and message ids together, and call onChange when asked
	 * and either changed.
	 *
	 * @param {object} parsed The ids, the account resolved
	 * @param {boolean} notify Whether to call onChange when the ids change
	 * @return {void}
	 */
	function publish(parsed, notify) {
		const changed =
			parsed.accountId !== ids.accountId.value
			|| parsed.messageId !== ids.messageId.value

		ids.accountId.value = parsed.accountId
		ids.messageId.value = parsed.messageId
		ids.isMessageView.value = parsed.messageId !== null
		if (notify && changed && onChange) {
			onChange(parsed)
		}
	}

	onMounted(() => {
		applyUrl(window.location.href, false)
		stopWatching = watchUrl((url) => applyUrl(url, true), debounceMs)
	})

	onBeforeUnmount(() => {
		generation++
		if (stopWatching) {
			stopWatching()
		}
	})

	return ids
}
