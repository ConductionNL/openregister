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
	const route = {
		register: obj?.register,
		schema: obj?.schemaId || obj?.schema,
		id: obj?.id || obj?.uuid,
	}
	return Object.values(route).every(Boolean) ? route : null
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

/** The object endpoint each kind posts to, below the object's own route. */
const ENDPOINTS = {
	note: 'notes',
	task: 'tasks',
	card: 'deck/new',
}

/**
 * Text a person typed, trimmed; '' when nothing was typed.
 *
 * @param {string} [value] The typed value.
 * @return {string} The trimmed text.
 */
function typed(value) {
	return (value || '').trim()
}

/**
 * The fields of a form that are filled in, under the names the body uses.
 *
 * @param {object} form What the person filled in.
 * @param {object} names Body field name per form field name.
 * @return {object} Only the filled-in fields, renamed.
 */
function filledFields(form, names) {
	const fields = {}
	for (const [from, to] of Object.entries(names)) {
		if (form[from]) {
			fields[to] = form[from]
		}
	}
	return fields
}

/**
 * The body of a note: the text, followed by the mail it came from.
 *
 * @param {object} form What the person filled in.
 * @param {{subject?: string, url?: string}} mail The open mail.
 * @return {object|null} The body, or null without text.
 */
function noteBody(form, mail) {
	const text = typed(form.text)
	if (!text) {
		return null
	}
	const reference = mailReference(mail)
	return { message: reference ? `${text}\n\n${reference}` : text }
}

/**
 * The body of a task: the title, the mail as description, and the optional due
 * date, assignee and task list.
 *
 * @param {object} form What the person filled in.
 * @param {{subject?: string, url?: string}} mail The open mail.
 * @return {object|null} The body, or null without a title.
 */
function taskBody(form, mail) {
	const title = typed(form.title)
	if (!title) {
		return null
	}
	const reference = mailReference(mail)
	return {
		summary: title,
		...(reference ? { description: reference } : {}),
		...taskOptionalFields(form),
	}
}

/**
 * The optional fields of a task the person filled in: due date, assignee
 * and task list.
 *
 * @param {object} form What the person filled in.
 * @return {object} The filled fields.
 */
function taskOptionalFields(form) {
	return filledFields(form, {
		due: 'due',
		assignee: 'assignee',
		calendarId: 'calendarId',
	})
}

/**
 * The body of a Deck card: board, stack and title, a link to the mail and the
 * optional due date (at five in the afternoon).
 *
 * @param {object} form What the person filled in.
 * @param {{subject?: string, url?: string}} mail The open mail.
 * @return {object|null} The body, or null without a title, board or stack.
 */
function cardBody(form, mail) {
	const title = typed(form.title)
	if (!title || !form.boardId || !form.stackId) {
		return null
	}
	return {
		boardId: Number(form.boardId),
		stackId: Number(form.stackId),
		title,
		...cardExtras(form, mail),
	}
}

/**
 * The optional fields of a Deck card: the mail as a link and the due date.
 *
 * @param {object} form What the person filled in.
 * @param {{subject?: string, url?: string}} mail The open mail.
 * @return {object} The description and duedate that are known.
 */
function cardExtras(form, mail) {
	const extras = {}
	if (mail?.url) extras.description = `[${mail.subject || mail.url}](${mail.url})`
	if (form.due) extras.duedate = `${form.due}T17:00:00`
	return extras
}

/** The body builder of each kind. */
const BODIES = {
	note: noteBody,
	task: taskBody,
	card: cardBody,
}

/**
 * The URL a kind of addition is posted to.
 *
 * @spec exclude Request plumbing of the connected-item actions.
 * @param {string} kind One of ADD_KINDS.
 * @param {object} route The connected item's register, schema and id.
 * @return {string} The URL
 */
function addUrl(kind, route) {
	return generateUrl(
		`/apps/openregister/api/objects/{register}/{schema}/{id}/${ENDPOINTS[kind]}`,
		route,
	)
}

/**
 * The request that adds a note, a task or a card to a connected item.
 *
 * @param {string} kind One of ADD_KINDS.
 * @param {{obj: object, form: object, mail?: {subject?: string, url?: string}}} input The connected item; what the
 *   person filled in (text, title, due (YYYY-MM-DD), boardId, stackId; for a task also assignee (uid) and
 *   calendarId (the task list)); and the open mail.
 * @return {{url: string, body: object}|null} The POST to make, or null when something required is missing.
 */
export function addRequest(kind, { obj, form, mail }) {
	const route = objectRoute(obj)
	if (!route || !Object.hasOwn(BODIES, kind)) {
		return null
	}
	const body = BODIES[kind](form, mail)
	return body ? { url: addUrl(kind, route), body } : null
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
