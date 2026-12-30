/*!
 * The schema providers section and its add/edit form: preset rows hide Remove
 * and lock their configuration, the credential is write-only, a connection test
 * renders the probe answer, and the nightly check switch writes its setting.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
import { readFileSync } from 'fs'
import { join } from 'path'
import SchemaProviders from './SchemaProviders.vue'
import {
	bodyFromForm,
	fieldEditable,
	formFromProvider,
} from '../../../modals/settings/schemaProviderForm.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), put: jest.fn(), delete: jest.fn() },
}))
jest.mock('@nextcloud/dialogs', () => ({ __esModule: true, showError: jest.fn() }))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) =>
		`/gen${url.replace(/\{(\w+)\}/g, (match, key) => params[key])}`,
}))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@conduction/nextcloud-vue', () => ({}))
jest.mock('../../../components/shared/SettingsSection.vue', () => ({}))
jest.mock('../../../modals/settings/EditSchemaProvider.vue', () => ({}))
jest.mock('./ConnectionTestIcon.vue', () => ({}))

const DON = {
	id: 'don',
	preset: 'don',
	kind: 'json-schema-tree',
	title: 'Developer Overheid (DON)',
	enabled: true,
	config: {
		repository: 'developer-overheid-nl/don-static',
		beta: true,
		idRewrite: { from: 'a', to: 'b' },
	},
	license: { spdx: 'EUPL-1.2' },
	slugPrefix: 'don-',
	allowedHosts: ['static.developer.overheid.nl'],
	hasSecret: false,
}
const OWN = {
	id: 'zuiddrecht',
	preset: null,
	kind: 'objecttypen-api',
	title: 'Objecttypen gemeente Zuiddrecht',
	enabled: true,
	config: { url: 'https://objecttypen.zuiddrecht.nl', checkBudget: 10 },
	license: { spdx: 'EUPL-1.2' },
	slugPrefix: '',
	allowedHosts: [],
	hasSecret: true,
}

/**
 * A section instance over plain state.
 *
 * @param {object} state Its state
 * @return {object} The instance
 */
function section(state = {}) {
	const vm = { ...SchemaProviders.data(), ...state }
	for (const [name, method] of Object.entries(SchemaProviders.methods)) {
		vm[name] = method.bind(vm)
	}
	vm.t = (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, key) => vars[key] ?? m)
	return vm
}

beforeEach(() => {
	jest.clearAllMocks()
})

describe('SchemaProviders section', () => {
	it('loads the providers and the nightly check summary', async () => {
		axios.get.mockResolvedValue({
			data: {
				results: [DON, OWN],
				nightlyCheck: {
					enabled: true,
					lastRun: '2026-12-23T03:00:00+00:00',
					providers: { don: { checked: 7, marked: 1 } },
				},
			},
		})
		const vm = section()
		await vm.load()
		expect(axios.get).toHaveBeenCalledWith(
			'/gen/apps/openregister/api/schema-providers',
		)
		expect(vm.providers.map((row) => row.id)).toEqual(['don', 'zuiddrecht'])
		expect(vm.nightlyLabel('don')).toBe('7 checked, 1 with an update')
		expect(vm.nightlyLabel('zuiddrecht')).toBe('–')
		expect(vm.loading).toBe(false)
	})

	it('shows an error and an empty list when the list cannot be read', async () => {
		axios.get.mockRejectedValue(new Error('down'))
		const vm = section({ providers: [DON] })
		await vm.load()
		expect(vm.providers).toEqual([])
		expect(showError).toHaveBeenCalled()
	})

	it('labels the credential state and never a credential', () => {
		const vm = section()
		expect(vm.credentialLabel(OWN)).toBe('Credential stored')
		expect(vm.credentialLabel(DON)).toBe('None')
		expect(vm.originLabel(DON)).toBe('Preset · beta')
		expect(vm.originLabel(OWN)).toBe('Own')
	})

	it('renders the probe result of a connection test', async () => {
		axios.post.mockResolvedValueOnce({
			data: { reachable: true, message: '38 objecttypes' },
		})
		const vm = section({ providers: [OWN] })
		expect(vm.probeLabel('zuiddrecht')).toBe('Not tested yet')
		await vm.probe(OWN)
		expect(axios.post).toHaveBeenCalledWith(
			'/gen/apps/openregister/api/schema-providers/zuiddrecht/probe',
		)
		expect(vm.probeLabel('zuiddrecht')).toBe('Reachable · 38 objecttypes')
		expect(vm.probeIcon('zuiddrecht')).toBe('success')

		axios.post.mockRejectedValueOnce({
			response: {
				data: {
					error: 'provider_auth_failed',
					message: 'check the API key',
				},
			},
		})
		await vm.probe(OWN)
		expect(vm.probeState('zuiddrecht')).toBe('failed')
		expect(vm.probeLabel('zuiddrecht')).toBe('Not reachable · check the API key')
		expect(vm.probing).toBe('')
	})

	it('switches a provider and puts the stored record in its row', async () => {
		axios.put.mockResolvedValue({ data: { ...DON, enabled: false } })
		const vm = section({ providers: [DON, OWN] })
		await vm.toggle(DON, false)
		expect(axios.put).toHaveBeenCalledWith(
			'/gen/apps/openregister/api/schema-providers/don',
			{ enabled: false },
		)
		expect(vm.providers[0].enabled).toBe(false)
		expect(vm.busy).toBe('')
	})

	it('never removes a preset and removes a custom provider', async () => {
		axios.delete.mockResolvedValue({ data: {} })
		const vm = section({ providers: [DON, OWN] })
		await vm.remove(DON)
		expect(axios.delete).not.toHaveBeenCalled()
		await vm.remove(OWN)
		expect(axios.delete).toHaveBeenCalledWith(
			'/gen/apps/openregister/api/schema-providers/zuiddrecht',
		)
		expect(vm.providers.map((row) => row.id)).toEqual(['don'])
	})

	it('writes the nightly check switch', async () => {
		axios.put.mockResolvedValue({
			data: { enabled: false, lastRun: null, providers: {} },
		})
		const vm = section()
		await vm.setNightly(false)
		expect(axios.put).toHaveBeenCalledWith(
			'/gen/apps/openregister/api/schema-provider-settings/nightly-check',
			{ enabled: false },
		)
		expect(vm.nightly.enabled).toBe(false)
		expect(vm.lastRunLabel()).toBe(
			'Imported schemas are not checked for updates.',
		)
	})

	it('appends a newly saved provider and closes the dialog', () => {
		const vm = section({ providers: [DON], editorOpen: true })
		vm.onSaved(OWN)
		expect(vm.providers.map((row) => row.id)).toEqual(['don', 'zuiddrecht'])
		expect(vm.editorOpen).toBe(false)
	})

	it('hides Remove on preset rows in the template', () => {
		const source = readFileSync(join(__dirname, 'SchemaProviders.vue'), 'utf8')
		expect(source).toMatch(
			/v-if="!provider\.preset"[\s\S]{0,200}remove\(provider\)/,
		)
	})
})

describe('schema provider form', () => {
	it('locks every field of a preset but its credential and enabled state', () => {
		expect(fieldEditable(DON, 'config')).toBe(false)
		expect(fieldEditable(DON, 'title')).toBe(false)
		expect(fieldEditable(DON, 'secret')).toBe(true)
		expect(fieldEditable(DON, 'enabled')).toBe(true)
		expect(fieldEditable(OWN, 'config')).toBe(true)
		expect(fieldEditable(OWN, 'id')).toBe(false)
		expect(fieldEditable(null, 'id')).toBe(true)
	})

	it('sends a preset only its enabled state and a typed credential', () => {
		const form = formFromProvider(DON)
		form.title = 'Changed'
		expect(bodyFromForm(form, DON)).toEqual({ enabled: true })
		form.secret = 'key'
		expect(bodyFromForm(form, DON)).toEqual({ enabled: true, secret: 'key' })
	})

	it('keeps a stored credential unless the admin replaces it', () => {
		const form = formFromProvider(OWN)
		expect(form.replaceSecret).toBe(false)
		form.secret = 'ignored'
		expect(bodyFromForm(form, OWN)).not.toHaveProperty('secret')
	})

	it('builds a custom body with the kind fields, hosts and hidden config kept', () => {
		const form = formFromProvider(OWN)
		form.allowedHosts = 'schemas.zuiddrecht.nl, other.example'
		const body = bodyFromForm(form, OWN)
		expect(body.config).toEqual({
			url: 'https://objecttypen.zuiddrecht.nl',
			checkBudget: 10,
		})
		expect(body.allowedHosts).toEqual(['schemas.zuiddrecht.nl', 'other.example'])
		expect(body.kind).toBe('objecttypen-api')
	})

	it('splits label languages and drops empty fields for a new RDF provider', () => {
		const form = formFromProvider(null)
		form.id = 'boom'
		form.title = 'Bomen'
		form.kind = 'rdf-vocabulary'
		form.config = {
			url: 'https://example.org/boom.ttl',
			shapesUrl: '',
			labelLanguages: 'nl, en',
			stale: 'x',
		}
		form.secret = 's3'
		const body = bodyFromForm(form, null)
		expect(body.config).toEqual({
			url: 'https://example.org/boom.ttl',
			labelLanguages: ['nl', 'en'],
		})
		expect(body.secret).toBe('s3')
		expect(body.id).toBe('boom')
	})

	it('gives every select in the dialog an inputLabel', () => {
		const source = readFileSync(
			join(__dirname, '../../../modals/settings/EditSchemaProvider.vue'),
			'utf8',
		)
		const selects = source.match(/<NcSelect[\s\S]*?\/>/g) || []
		expect(selects.length).toBeGreaterThan(0)
		for (const select of selects) {
			expect(select).toMatch(/inputLabel=/)
		}
	})
})
