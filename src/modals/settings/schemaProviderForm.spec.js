/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The schema provider form: stored provider to form state and form state to
 * request body.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */

import { bodyFromForm, formFromProvider } from './schemaProviderForm.js'

const STORED = {
	id: 'rdf-own',
	title: 'Own vocabulary',
	kind: 'rdf-vocabulary',
	enabled: true,
	config: {
		url: 'https://example.org/v.ttl',
		labelLanguages: ['nl', 'en'],
		idRewrite: { from: 'a', to: 'b' },
	},
	license: { spdx: 'EUPL-1.2' },
	slugPrefix: 'own-',
	allowedHosts: ['a.example.org', 'b.example.org'],
	hasSecret: true,
}

describe('formFromProvider', () => {
	it('gives an empty custom form without a provider', () => {
		expect(formFromProvider(null)).toEqual({
			id: '',
			title: '',
			kind: 'json-schema-url',
			enabled: true,
			config: {},
			license: { spdx: '', name: '', url: '', attribution: '' },
			slugPrefix: '',
			allowedHosts: '',
			secret: '',
			replaceSecret: true,
		})
	})

	it('turns lists into text and never carries the credential', () => {
		const form = formFromProvider(STORED)
		expect(form.config.labelLanguages).toBe('nl, en')
		expect(form.config.idRewrite).toEqual({ from: 'a', to: 'b' })
		expect(form.license).toEqual({
			spdx: 'EUPL-1.2',
			name: '',
			url: '',
			attribution: '',
		})
		expect(form.allowedHosts).toBe('a.example.org, b.example.org')
		expect(form.secret).toBe('')
		expect(form.replaceSecret).toBe(false)
	})

	it('does not change the stored configuration', () => {
		formFromProvider(STORED)
		expect(STORED.config.labelLanguages).toEqual(['nl', 'en'])
	})
})

describe('bodyFromForm', () => {
	it('sends only enabled and a typed credential for a preset', () => {
		const form = {
			...formFromProvider(STORED),
			replaceSecret: true,
			secret: 'tok',
		}
		expect(bodyFromForm(form, { ...STORED, preset: 'don' })).toEqual({
			enabled: true,
			secret: 'tok',
		})
	})

	it('keeps hidden keys of an existing provider and drops empty fields', () => {
		const form = formFromProvider(STORED)
		form.config.shapesUrl = ''
		form.license.attribution = '  Gemeente  '
		form.title = ' Own vocabulary '
		expect(bodyFromForm(form, STORED)).toEqual({
			enabled: true,
			id: 'rdf-own',
			title: 'Own vocabulary',
			kind: 'rdf-vocabulary',
			config: {
				idRewrite: { from: 'a', to: 'b' },
				url: 'https://example.org/v.ttl',
				labelLanguages: ['nl', 'en'],
			},
			license: { spdx: 'EUPL-1.2', attribution: 'Gemeente' },
			slugPrefix: 'own-',
			allowedHosts: ['a.example.org', 'b.example.org'],
		})
	})

	it('sends no hidden keys and no credential for a new provider without one', () => {
		const form = formFromProvider(null)
		form.id = 'new-one'
		form.config = { url: 'https://example.org/s.json', stray: 1 }
		const body = bodyFromForm(form, null)
		expect(body.config).toEqual({ url: 'https://example.org/s.json' })
		expect(body).not.toHaveProperty('secret')
	})
})
