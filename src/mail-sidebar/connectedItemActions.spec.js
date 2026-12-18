/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import {
	addRequest,
	mailReference,
	objectRoute,
	openMailUrl,
} from './connectedItemActions.js'

jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		path.replace(/\{(\w+)\}/g, (match, key) => params[key]),
}))

const item = { uuid: 'u-1', id: 'u-1', register: 7, schemaId: 12, schema: 'case' }
const mail = {
	subject: 'Wdto: reactie Koepel',
	url: 'https://cloud.example/apps/mail/box/3/thread/42',
}

describe('connectedItemActions', () => {
	it('routes on the item register, schema id and id', () => {
		expect(objectRoute(item)).toEqual({ register: 7, schema: 12, id: 'u-1' })
		expect(objectRoute({ uuid: 'x' })).toBeNull()
	})

	it('names the mail by subject and address', () => {
		expect(mailReference(mail)).toBe(
			'Wdto: reactie Koepel\nhttps://cloud.example/apps/mail/box/3/thread/42',
		)
		expect(mailReference({})).toBe('')
	})

	it('writes a note with the mail under it', () => {
		const request = addRequest('note', {
			obj: item,
			form: { text: ' Bellen met Hanna ' },
			mail,
		})
		expect(request.url).toBe('/apps/openregister/api/objects/7/12/u-1/notes')
		expect(request.body.message).toBe(
			`Bellen met Hanna\n\n${mailReference(mail)}`,
		)
		expect(
			addRequest('note', { obj: item, form: { text: '  ' }, mail }),
		).toBeNull()
	})

	it('writes a task with its due date and the mail as description', () => {
		const request = addRequest('task', {
			obj: item,
			form: { title: 'Reactie verwerken', due: '2026-12-10' },
			mail,
		})
		expect(request.url).toBe('/apps/openregister/api/objects/7/12/u-1/tasks')
		expect(request.body).toEqual({
			summary: 'Reactie verwerken',
			due: '2026-12-10',
			description: mailReference(mail),
		})
	})

	it('creates a card on the chosen board and list, linking the mail', () => {
		const request = addRequest('card', {
			obj: item,
			form: {
				title: 'Reactie Koepel',
				boardId: '3',
				stackId: '9',
				due: '2026-12-10',
			},
			mail,
		})
		expect(request.url).toBe('/apps/openregister/api/objects/7/12/u-1/deck/new')
		expect(request.body).toEqual({
			boardId: 3,
			stackId: 9,
			title: 'Reactie Koepel',
			duedate: '2026-12-10T17:00:00',
			description: `[Wdto: reactie Koepel](${mail.url})`,
		})
		expect(
			addRequest('card', {
				obj: item,
				form: { title: 'x', boardId: 3 },
				mail,
			}),
		).toBeNull()
	})

	it('sends the assignee and the task list a task is for', () => {
		const request = addRequest('task', {
			obj: item,
			form: { title: 'Bel terug', assignee: 'annemiek', calendarId: 10 },
			mail,
		})
		expect(request.body.assignee).toBe('annemiek')
		expect(request.body.calendarId).toBe(10)
	})

	it('leaves assignee and list out when none is picked', () => {
		const request = addRequest('task', {
			obj: item,
			form: { title: 'Bel terug' },
			mail,
		})
		expect(request.body).not.toHaveProperty('assignee')
		expect(request.body).not.toHaveProperty('calendarId')
	})

	it('refuses an unknown kind and an untitled task', () => {
		expect(
			addRequest('poll', { obj: item, form: { title: 'x' }, mail }),
		).toBeNull()
		expect(
			addRequest('task', { obj: item, form: { title: '' }, mail }),
		).toBeNull()
	})

	it('refuses every kind for an item without a complete route', () => {
		for (const kind of ['note', 'task', 'card']) {
			expect(
				addRequest(kind, {
					obj: { uuid: 'x' },
					form: { text: 'a', title: 'a', boardId: 1, stackId: 2 },
					mail,
				}),
			).toBeNull()
		}
	})

	it('writes the bare text and title when the mail is unknown', () => {
		expect(
			addRequest('note', {
				obj: item,
				form: { text: 'Alleen tekst' },
				mail: {},
			}).body,
		).toEqual({ message: 'Alleen tekst' })
		expect(
			addRequest('task', {
				obj: item,
				form: { title: 'Alleen titel' },
				mail: undefined,
			}).body,
		).toEqual({ summary: 'Alleen titel' })
	})

	it('creates a card without description or due date when neither is known', () => {
		const request = addRequest('card', {
			obj: item,
			form: { title: 'Kaart', boardId: 3, stackId: 9 },
			mail: { subject: 'Onderwerp' },
		})
		expect(request.body).toEqual({ boardId: 3, stackId: 9, title: 'Kaart' })
		expect(
			addRequest('card', {
				obj: item,
				form: { title: '  ', boardId: 3, stackId: 9 },
				mail,
			}),
		).toBeNull()
	})

	it('links a card by its address when the mail has no subject', () => {
		const request = addRequest('card', {
			obj: item,
			form: { title: 'Kaart', boardId: 3, stackId: 9 },
			mail: { url: 'https://m.example/1' },
		})
		expect(request.body.description).toBe(
			'[https://m.example/1](https://m.example/1)',
		)
	})

	it('refuses a kind that is only an inherited property name', () => {
		expect(
			addRequest('toString', { obj: item, form: { title: 'x' }, mail }),
		).toBeNull()
		expect(
			addRequest('constructor', { obj: item, form: { title: 'x' }, mail }),
		).toBeNull()
	})

	it('takes the open page as the mail address, without its fragment', () => {
		expect(
			openMailUrl({ href: 'https://c.example/apps/mail/box/3/thread/42#x' }),
		).toBe('https://c.example/apps/mail/box/3/thread/42')
		expect(openMailUrl(null)).toBe('')
	})
})
