/**
 * Read the account, mailbox and message ids from a Mail app URL.
 *
 * No imports: the Mail page entry (src/mail-sidebar.js) uses it to wait for an
 * open message before it loads anything of the sidebar app.
 *
 * @package
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */

// The Mail routes the sidebar recognises, most specific first, and the ids each yields.
// Path routes carry no account id; it is resolved through Mail's API afterwards.
const MAIL_URL_ROUTES = [
	// Path-based routing with thread: /apps/mail/box/{filter?}/{boxId}/thread/{threadId}.
	// boxId is a numeric mailbox id, or 'priority'/'starred' for a unified box.
	[
		/\/apps\/mail\/box\/(?:[^/]+\/)?(\w+)\/thread\/(\d+)/,
		(match) => ({
			accountId: null,
			mailboxId: numericId(match[1]),
			messageId: parseInt(match[2], 10),
		}),
	],
	// Path-based routing without thread: /apps/mail/box/{filter?}/{mailboxId}.
	[
		/\/apps\/mail\/box\/(?:[^/]+\/)?(\d+)\/?$/,
		(match) => ({
			accountId: null,
			mailboxId: parseInt(match[1], 10),
			messageId: null,
		}),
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
		(match) => ({
			accountId: parseInt(match[1], 10),
			mailboxId: null,
			messageId: null,
		}),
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

/**
 * Whether the page shows an open message, read the way the sidebar's URL
 * observer reads it (the hash for legacy Mail, else the full URL).
 *
 * @param {{hash: string, href: string}} location The window location.
 * @return {boolean} True when a message is open.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
export function isMessageView(location) {
	return parseMailUrl(location.hash || location.href).messageId !== null
}
