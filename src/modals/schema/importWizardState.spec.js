/*!
 * The import wizard's step logic: which step may move on, the include map,
 * the reference plan and the payload the import route reads.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	canLeaveStep,
	importedReferenceCount,
	importPayload,
	includedProperties,
	initialInclude,
	initialPlan,
	isNotice,
	planToSend,
	propertyWarnings,
	resultRows,
	undecidedReferences,
	UPLOAD_SOURCE,
	uploadFormat,
	uploadPayload,
	warningText,
} from './importWizardState.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) =>
		s.replace(/{(\w+)}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
}))

const preview = {
	slug: 'don-api',
	properties: {
		name: { type: 'string' },
		owner: { type: 'string', format: 'uuid' },
	},
	references: [
		{
			property: 'owner',
			resolvedUrl: 'https://x/organisation',
			suggested: 'imported',
		},
		{
			property: 'lifecycle',
			resolvedUrl: 'https://x/lifecycle',
			suggested: 'bound',
			boundTo: 'lifecycle',
		},
	],
}

describe('canLeaveStep', () => {
	it('needs a provider on the first step', () => {
		expect(canLeaveStep('provider', {})).toBe(false)
		expect(canLeaveStep('provider', { providerId: 'don' })).toBe(true)
	})

	it('needs a pick, or pasted content for an own file', () => {
		expect(canLeaveStep('find', { providerId: 'don' })).toBe(false)
		expect(canLeaveStep('find', { providerId: 'don', reference: 'api' })).toBe(
			true,
		)
		expect(
			canLeaveStep('find', { providerId: UPLOAD_SOURCE, uploadContent: '  ' }),
		).toBe(false)
		expect(
			canLeaveStep('find', {
				providerId: UPLOAD_SOURCE,
				uploadContent: '@prefix ex: <x> .',
			}),
		).toBe(true)
	})

	it('refuses the preview step with an undecided reference', () => {
		const state = {
			preview,
			include: initialInclude(preview),
			plan: { owner: { mode: 'imported' }, lifecycle: { mode: 'bound' } },
		}
		expect(canLeaveStep('preview', state)).toBe(false)
		state.plan.lifecycle.schema = 'lifecycle'
		expect(canLeaveStep('preview', state)).toBe(true)
	})

	it('refuses the preview step with no property included', () => {
		const state = {
			preview,
			include: { name: false, owner: false },
			plan: initialPlan(preview.references),
		}
		expect(canLeaveStep('preview', state)).toBe(false)
	})

	it('needs a valid, free slug on the target step', () => {
		expect(canLeaveStep('target', { slug: 'Bad Slug' })).toBe(false)
		expect(canLeaveStep('target', { slug: 'don-api', slugCollides: true })).toBe(
			false,
		)
		expect(canLeaveStep('target', { slug: 'don-api' })).toBe(true)
		expect(canLeaveStep('result', {})).toBe(false)
	})
})

describe('include and plan', () => {
	it('starts with every property included', () => {
		expect(includedProperties(initialInclude(preview))).toEqual([
			'name',
			'owner',
		])
		expect(initialInclude(null)).toEqual({})
	})

	it('starts every reference on its suggestion', () => {
		const plan = initialPlan(preview.references)
		expect(plan).toEqual({
			owner: { mode: 'imported' },
			lifecycle: { mode: 'bound', schema: 'lifecycle' },
		})
		expect(undecidedReferences(preview.references, plan)).toEqual([])
		expect(importedReferenceCount(plan)).toBe(1)
	})

	it('offers an allOf parent as a reference that starts on link and can be inlined', () => {
		const parent = {
			kind: 'allOf',
			property: 'allOf:Problem details',
			resolvedUrl: 'https://static.example/adr/problem-details',
			suggested: 'imported',
		}
		const plan = initialPlan([parent])
		expect(plan).toEqual({ 'allOf:Problem details': { mode: 'imported' } })
		expect(planToSend(plan, true)).toEqual(plan)
		expect(planToSend(plan, false)).toEqual({ 'allOf:Problem details': { mode: 'inline' } })
	})

	it('sends imported references as inline when the user does not import them too', () => {
		const plan = { owner: { mode: 'imported' }, other: { mode: null } }
		expect(planToSend(plan, true)).toEqual({ owner: { mode: 'imported' } })
		expect(planToSend(plan, false)).toEqual({ owner: { mode: 'inline' } })
	})
})

describe('payloads', () => {
	it('builds the provider import body from the toggles', () => {
		const body = importPayload({
			providerId: 'don',
			reference: 'api',
			include: { name: true, owner: false },
			plan: { owner: { mode: 'inline' } },
			slug: 'don-api',
			title: 'API',
			targetRegister: 3,
			importReferences: true,
		})
		expect(body).toEqual({
			reference: 'api',
			include: ['name'],
			referencePlan: { owner: { mode: 'inline' } },
			slug: 'don-api',
			title: 'API',
			targetRegister: 3,
			labelLanguage: undefined,
		})
	})

	it('builds the upload body with the format from the file name', () => {
		const state = {
			providerId: UPLOAD_SOURCE,
			uploadContent: 'x',
			uploadFileName: 'boom.ttl',
			include: {},
			plan: {},
			slug: 'boom',
			labelLanguage: 'nl',
		}
		expect(uploadPayload(state)).toEqual({
			content: 'x',
			fileName: 'boom.ttl',
			format: 'turtle',
			targetRegister: undefined,
		})
		expect(importPayload(state)).toMatchObject({
			content: 'x',
			format: 'turtle',
			slug: 'boom',
			labelLanguage: 'nl',
		})
		expect(uploadFormat('a.JSONLD')).toBe('jsonld')
		expect(uploadFormat('a.json')).toBe('json')
		expect(uploadFormat()).toBe('auto')
	})
})

describe('result and warnings', () => {
	it('lists created, skipped and dropped entries with their reasons', () => {
		const rows = resultRows({
			requested: 3,
			created: [{ reference: 'api', slug: 'don-api', id: 9 }],
			skipped: [{ reference: 'organisation', reason: 'not in batch' }],
			dropped: [{ reference: 'x', reason: 'invalid format' }],
		})
		expect(rows.map((row) => row.outcome)).toEqual([
			'created',
			'skipped',
			'dropped',
		])
		expect(rows[0]).toMatchObject({ name: 'don-api', id: 9 })
		expect(rows[2].reason).toBe('invalid format')
		expect(resultRows(null)).toEqual([])
	})

	it('matches warnings to their property', () => {
		const warnings = [
			{ path: 'properties.owner.format', message: 'format moved' },
			{ path: 'name', message: 'nullable dropped' },
			'plain',
		]
		expect(propertyWarnings(warnings, 'owner')).toEqual(['format moved'])
		expect(propertyWarnings(warnings, 'name')).toEqual(['nullable dropped'])
		expect(warningText(warnings[0])).toBe(
			'properties.owner.format: format moved',
		)
		expect(warningText('plain')).toBe('plain')
		expect(warningText({ message: 'm' })).toBe('m')
	})

	it('tells a repository note from a warning', () => {
		expect(isNotice({ code: 'served_from_repository', message: 'm' })).toBe(true)
		expect(isNotice({ code: 'other', message: 'm' })).toBe(false)
		expect(isNotice({ path: 'name', message: 'm' })).toBe(false)
		expect(isNotice('served_from_repository')).toBe(false)
		expect(isNotice(null)).toBe(false)
	})
})
