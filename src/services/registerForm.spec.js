/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	registerFormSchema,
	registerPayload,
	schemaOptionsOf,
} from './registerForm.js'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('registerFormSchema', () => {
	it('requires a title and a slug and orders the four shared fields', () => {
		const schema = registerFormSchema()
		expect(schema.required).toEqual(['title', 'slug'])
		const fields = Object.entries(schema.properties).sort(
			([, a], [, b]) => a.order - b.order,
		)
		expect(fields.map(([key]) => key)).toEqual([
			'title',
			'slug',
			'description',
			'schemas',
		])
		expect(schema.properties.title).toMatchObject({
			required: true,
			minLength: 1,
			type: 'string',
		})
		expect(schema.properties.description.required).toBeUndefined()
		expect(schema.properties.schemas.type).toBe('array')
	})

	it('adds the extra properties of an edit form without losing the shared ones', () => {
		const schema = registerFormSchema({ extra: { type: 'string', order: 9 } })
		expect(Object.keys(schema.properties)).toEqual([
			'title',
			'slug',
			'description',
			'schemas',
			'extra',
		])
	})

	it('lets an extra property replace a shared one', () => {
		const schema = registerFormSchema({
			slug: { type: 'string', title: 'Own', order: 2 },
		})
		expect(schema.properties.slug.title).toBe('Own')
	})

	it('builds fresh objects on every call', () => {
		expect(registerFormSchema().properties.title).not.toBe(
			registerFormSchema().properties.title,
		)
	})
})

describe('schemaOptionsOf', () => {
	it('offers each schema by id and title', () => {
		expect(
			schemaOptionsOf([
				{ id: 1, title: 'A', extra: true },
				{ id: 2, title: 'B' },
			]),
		).toEqual([
			{ id: 1, label: 'A' },
			{ id: 2, label: 'B' },
		])
		expect(schemaOptionsOf([])).toEqual([])
	})
})

describe('registerPayload', () => {
	it('sends the schema ids when the form holds schema objects', () => {
		expect(
			registerPayload({ title: 'T', schemas: [{ id: 4, title: 'x' }, 7] }),
		).toEqual({
			title: 'T',
			schemas: [4, 7],
		})
	})

	it('sends an empty list when the form has no schemas', () => {
		expect(registerPayload({ title: 'T' }).schemas).toEqual([])
		expect(registerPayload({ title: 'T', schemas: null }).schemas).toEqual([])
	})

	it('keeps every other field and does not change the form', () => {
		const form = { title: 'T', slug: 's', schemas: [{ id: 1 }] }
		const payload = registerPayload(form)
		expect(payload.slug).toBe('s')
		expect(form.schemas).toEqual([{ id: 1 }])
	})
})
