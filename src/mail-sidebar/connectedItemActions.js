/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the mail panel writes when someone adds a note, a task or a Deck card
 * to an item the open mail is connected to. Each lands on the item through the
 * object's own endpoints (notes, tasks, deck/new) and carries the mail it came
 * from: its subject and the address that opens it in Mail again.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */

import { generateUrl } from '@nextcloud/router'

/** The three things the panel can add to a connected item. */
export const ADD_KINDS = ['note', 'task', 'card']

/**
 * The register, schema and id an object endpoint takes.
 *
 * @param {object} obj A connected item, as the linked-objects lookup returns it.
 * @return {{register: *, schema: *, id: *}|null} The route, or null when incomplete.
 */
export function objectRoute(obj) {
	const register = obj?.register
	const schema = obj?.schemaId || obj?.schema
	const id = obj?.id || obj?.uuid
	if (!register || !schema || !id) {
		return null
	}
	return { register, schema, id }
}

/**
 * The lines that say which mail something came from.
 *
 * @param {{subject?: string, url?: string}} mail The open mail.
 * @return {string} Subject and address, each on its own line; '' when neither is known.
 */
export function mailReference(mail) {
	return [mail?.subject, mail?.url].filter(Boolean).join('\n')
}

/**
 * The request that adds a note, a task or a card to a connected item.
 *
 * @param {string} kind One of ADD_KINDS.
 * @param {object} obj The connected item.
 * @param {object} form What the person filled in: text, title, due (YYYY-MM-DD), boardId, stackId; for a task
 *   also assignee (uid) and calendarId (the task list).
 * @param {{subject?: string, url?: string}} mail The open mail.
 * @return {{url: string, body: object}|null} The POST to make, or null when something required is missing.
 */
export function addRequest(kind, obj, form, mail) {
	const route = objectRoute(obj)
	if (!route) {
		return null
	}
	const reference = mailReference(mail)
	if (kind === 'note') {
		const text = (form.text || '').trim()
		if (!text) {
			return null
		}
		return {
			url: generateUrl('/apps/openregister/api/objects/{register}/{schema}/{id}/notes', route),
			body: { message: reference ? `${text}\n\n${reference}` : text },
		}
	}
	const title = (form.title || '').trim()
	if (!title) {
		return null
	}
	if (kind === 'task') {
		const body = { summary: title }
		if (reference) body.description = reference
		if (form.due) body.due = form.due
		if (form.assignee) body.assignee = form.assignee
		if (form.calendarId) body.calendarId = form.calendarId
		return {
			url: generateUrl('/apps/openregister/api/objects/{register}/{schema}/{id}/tasks', route),
			body,
		}
	}
	if (kind === 'card') {
		if (!form.boardId || !form.stackId) {
			return null
		}
		const body = { boardId: Number(form.boardId), stackId: Number(form.stackId), title }
		if (mail?.url) body.description = `[${mail.subject || mail.url}](${mail.url})`
		if (form.due) body.duedate = `${form.due}T17:00:00`
		return {
			url: generateUrl('/apps/openregister/api/objects/{register}/{schema}/{id}/deck/new', route),
			body,
		}
	}
	return null
}

/**
 * The address that opens the mail that is open now, absolute so it works from
 * a note, a task or a card.
 *
 * @param {Location} [location] The page's location; window.location by default.
 * @return {string} The address, or '' outside a browser.
 */
export function openMailUrl(location = globalThis.window?.location) {
	if (!location || !location.href) {
		return ''
	}
	return location.href.split('#')[0]
}
