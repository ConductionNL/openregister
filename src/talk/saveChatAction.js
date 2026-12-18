/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Talk action "Save chat to object": read the conversation the action was
 * run in, through Talk's own chat API as the signed-in user, and save it as a
 * text file on the register object the caller picks.
 *
 * Registered from the Talk script entry (talk-actions.js), which
 * TalkAppScriptListener adds to Talk's page. Talk offers other apps message
 * actions, so the action sits in a message's menu and saves the conversation
 * that message belongs to.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-talk-action-saves-a-conversation-to-a-register-object
 */

import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateOcsUrl } from '@nextcloud/router'

/** Messages asked of Talk per page (Talk's own maximum). */
export const PAGE_SIZE = 200

/** The most messages one save reads; the server refuses more (TalkChatExporter::MAX_MESSAGES). */
export const MAX_MESSAGES = 5000

/**
 * A Talk message's text with its placeholders (`{file}`, `{mention-user1}`)
 * replaced by the names Talk gives them.
 *
 * @param {object} message A Talk chat message
 * @return {string}
 */
export function messageText(message) {
	const parameters = message?.messageParameters ?? {}
	return String(message?.message ?? '').replace(/{([\w-]+)}/g, (whole, key) => {
		const name = parameters?.[key]?.name
		return typeof name === 'string' && name !== '' ? name : whole
	})
}

/**
 * The conversation's messages, oldest first, as the transcript route takes them.
 *
 * Reads backwards from the newest message, a page at a time, until Talk has no
 * older ones or MAX_MESSAGES are read. System messages (joins, renames, calls)
 * are left out: the transcript is what people wrote.
 *
 * @param {string} token The conversation token
 * @return {Promise<Array<{timestamp: number, actorDisplayName: string, message: string}>>}
 */
export async function fetchConversationMessages(token) {
	const url = generateOcsUrl('apps/spreed/api/v1/chat/{token}', { token })
	const messages = []
	let cursor = null
	let read = 0
	do {
		const page = await fetchPage(url, cursor)
		read += page.length
		messages.push(...transcriptEntries(page))
		cursor = read < MAX_MESSAGES ? olderCursor(page, cursor) : null
	} while (cursor !== null)
	return messages.slice(0, MAX_MESSAGES).sort((a, b) => a.timestamp - b.timestamp)
}

/**
 * One page of messages older than `lastKnownMessageId` (the newest without
 * one), without moving the reader's read marker.
 *
 * @param {string} url The chat endpoint
 * @param {number|null} lastKnownMessageId The oldest message read so far
 * @return {Promise<Array<object>>} The page; empty when Talk has nothing older
 */
async function fetchPage(url, lastKnownMessageId) {
	const params = { lookIntoFuture: 0, limit: PAGE_SIZE, setReadMarker: 0 }
	if (lastKnownMessageId !== null) {
		params.lastKnownMessageId = lastKnownMessageId
	}
	try {
		const { data } = await axios.get(url, { params })
		return pageOf(data)
	} catch (e) {
		// Talk answers 304 when there is nothing older: the read is complete.
		if (e?.response?.status === 304) {
			return []
		}
		throw e
	}
}

/**
 * The messages in Talk's answer; anything but a list is none.
 *
 * @param {object} data Talk's answer
 * @return {Array<object>}
 */
function pageOf(data) {
	const page = data?.ocs?.data
	return Array.isArray(page) ? page : []
}

/**
 * The transcript entries of a page: what people wrote, system messages left out.
 *
 * @param {Array<object>} page Talk chat messages
 * @return {Array<{timestamp: number, actorDisplayName: string, message: string}>}
 */
function transcriptEntries(page) {
	return page
		.filter((message) => !isSystemMessage(message))
		.map((message) => ({
			timestamp: Number(message?.timestamp ?? 0),
			actorDisplayName: String(message?.actorDisplayName ?? ''),
			message: messageText(message),
		}))
}

/**
 * Whether a Talk message is a system message (a join, a rename, a call).
 *
 * @param {object} message A Talk chat message
 * @return {boolean}
 */
function isSystemMessage(message) {
	return typeof message?.systemMessage === 'string' && message.systemMessage !== ''
}

/**
 * The id to read older messages from, or null when this page was the last:
 * a short page, a page without ids, or one that did not get any older.
 *
 * @param {Array<object>} page Talk chat messages
 * @param {number|null} previous The id this page was read from
 * @return {number|null}
 */
function olderCursor(page, previous) {
	const oldest = Math.min(
		...page.map((message) => Number(message?.id)).filter(Number.isFinite),
	)
	if (page.length < PAGE_SIZE || !Number.isFinite(oldest) || oldest === previous) {
		return null
	}
	return oldest
}

/**
 * Import the modules the picker needs, in one chunk.
 *
 * @return {Promise<Array<object>>} The four modules
 */
function importPickerModules() {
	return Promise.all([
		import(
			/* webpackChunkName: "talk-actions-app" */ '@nextcloud/vue/functions/dialog'
		),
		import(
			/* webpackChunkName: "talk-actions-app" */ '../dialogs/files/AttachToObjectDialog.vue'
		),
		import(/* webpackChunkName: "talk-actions-app" */ '@nextcloud/dialogs'),
		import(
			/* webpackChunkName: "talk-actions-app" */ '../services/libraryTranslations.js'
		),
	])

}

/**
 * The picker, its dialog and the toasts, loaded on first use so Talk's page
 * stays light for everyone who never runs the action. The dialog shell draws
 * nextcloud-vue's own labels (Close, Cancel), so they are registered here too.
 *
 * @return {Promise<{spawnDialog: (dialog: object, props: object) => Promise<object|undefined>, AttachToObjectDialog: object, showError: (text: string) => void, showSuccess: (text: string) => void}>}
 */
async function loadPicker() {
	const [
		{ spawnDialog },
		{ default: AttachToObjectDialog },
		{ showError, showSuccess },
		{ registerLibraryTranslations },
	] = await importPickerModules()
	registerLibraryTranslations()
	return { spawnDialog, AttachToObjectDialog, showError, showSuccess }
}

/**
 * The conversation's messages, or null after telling the caller why there are
 * none to save.
 *
 * @param {string} token The conversation token
 * @param {(text: string) => void} showError The error toast
 * @return {Promise<Array<object>|null>}
 */
async function messagesToSave(token, showError) {
	let messages
	try {
		messages = await fetchConversationMessages(token)
	} catch {
		showError(t('openregister', 'The conversation could not be read.'))
		return null
	}
	if (messages.length === 0) {
		showError(t('openregister', 'The conversation has no messages to save.'))
		return null
	}
	return messages
}

/**
 * Report what the picker did.
 *
 * @param {object|undefined} saved What the picker resolved with
 * @param {{showError: (text: string) => void, showSuccess: (text: string) => void}} toasts The toasts
 * @return {boolean|null} true when saved, false on a failure, null when closed without a pick
 */
function reportSaved(saved, { showError, showSuccess }) {
	if (!saved) {
		// Closed without picking: not a failure, nothing to report.
		return null
	}
	if (!Array.isArray(saved.attached) || saved.attached.length === 0) {
		showError(t('openregister', 'The file could not be added to the object.'))
		return false
	}
	showSuccess(t('openregister', 'Added to {title}', { title: saved.object.title }))
	return true
}

/**
 * The conversation's name as Talk shows it.
 *
 * @param {{displayName?: string, name?: string}} metadata The conversation
 * @return {string}
 */
function conversationName(metadata) {
	return String(metadata.displayName || metadata.name || '')
}

/**
 * Save the conversation a Talk message belongs to.
 *
 * Talk calls this with the message the menu was opened on and the
 * conversation it belongs to (`metadata`).
 *
 * @param {{metadata?: {token?: string, displayName?: string, name?: string}}} context What Talk hands the action
 * @return {Promise<boolean|null>} true when saved, false on a failure, null when closed without a pick
 */
export async function saveChat({ metadata } = {}) {
	const token = metadata?.token
	if (typeof token !== 'string' || token === '') return null
	const picker = await loadPicker()
	const messages = await messagesToSave(token, picker.showError)
	if (messages === null) return false
	const conversation = conversationName(metadata)
	const chat = { conversation, messages }
	const saved = await picker.spawnDialog(picker.AttachToObjectDialog, { chat })
	return reportSaved(saved, picker)
}

/**
 * The Talk message action, labelled in the caller's language.
 *
 * Built when it is registered rather than at load, so the label is translated
 * with the catalogue Nextcloud adds beside the script.
 *
 * @return {{label: string, icon: string, callback: (context: object) => Promise<boolean|null>}}
 */
export function createSaveChatAction() {
	return {
		label: t('openregister', 'Save chat to object'),
		icon: 'icon-folder',
		callback: saveChat,
	}
}

/**
 * Register the action with Talk, when Talk offers message actions.
 *
 * @param {object|undefined} talk Talk's frontend API (`window.OCA.Talk`)
 * @return {boolean} Whether the action was registered
 */
export function registerSaveChatAction(talk = window.OCA?.Talk) {
	if (typeof talk?.registerMessageAction !== 'function') {
		return false
	}
	talk.registerMessageAction(createSaveChatAction())
	return true
}
