/*!
 * The Dutch API design rules dialog: reads a register's report, shows the rules
 * grouped by result with their findings, and lets an administrator probe.
 *
 * @spec openspec/specs/oas-validation/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { mount } from '@vue/test-utils'
import NlGovConformanceDialog, {
	groupRules,
	reportFromDocument,
	RESULT_ORDER,
} from './NlGovConformanceDialog.vue'

jest.mock('@nextcloud/auth', () => ({ getCurrentUser: jest.fn() }))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) =>
		`/gen${url.replace(/{(\w+)}/g, (m, k) => String(params[k]))}`,
}))
jest.mock('@nextcloud/vue', () => ({
	NcDialog: {
		name: 'NcDialog',
		props: ['name', 'size', 'open'],
		template:
			'<div class="dialog"><h2>{{ name }}</h2><slot /><div class="actions"><slot name="actions" /></div></div>',
	},
	NcButton: {
		name: 'NcButton',
		props: ['disabled', 'variant'],
		emits: ['click'],
		template:
			'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcLoadingIcon: { name: 'NcLoadingIcon', template: '<span class="loading" />' },
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type'],
		template: '<div class="note"><slot /></div>',
	},
}))
// The dialog mounts CnDialog, the fleet dialog shell; serve it the NcDialog stand-in above under its own name.
jest.mock('@conduction/nextcloud-vue', () => ({
	...jest.requireActual('@conduction/nextcloud-vue'),
	CnDialog: { ...jest.requireMock('@nextcloud/vue').NcDialog, name: 'CnDialog' },
}))

const report = {
	ruleset: '2.2.1',
	generatedAt: 'not a date',
	probedAt: null,
	rules: [
		{
			id: '/core/semver',
			title: 'Semantic versioning',
			kind: 'document',
			result: 'fail',
			findings: [
				{ path: 'info.version', message: '"1.0" is not a semantic version' },
			],
		},
		{
			id: '/core/no-trailing-slash',
			title: 'No trailing slash',
			kind: 'document',
			result: 'pass',
			findings: [],
		},
		{
			id: '/core/uri-version',
			title: 'Major version in the URI',
			kind: 'document',
			result: 'deviation',
			deviation: 'The version is negotiated by header',
			findings: [],
		},
		{
			id: '/core/version-header',
			title: 'Version header',
			kind: 'response',
			result: 'not-probed',
			findings: [],
		},
		{
			id: '/core/naming-resources',
			title: 'Resource names',
			kind: 'functional',
			result: 'manual',
		},
		{
			id: '/core/http-methods',
			title: 'HTTP methods',
			kind: 'document',
			result: 'pass',
			findings: [],
		},
	],
	counts: { pass: 2, fail: 1, deviation: 1, manual: 1, 'not-probed': 1 },
}

const COLUMNS = [
	'id',
	'title',
	'level',
	'result',
	'findingCount',
	'findings',
	'deviation',
	'ruleset',
	'probedAt',
]

/**
 * The engine's json document of the register template for a report: its rule-list section has one row per rule.
 *
 * @param {object} fixture The report
 * @return {object} The document
 */
function engineDocument(fixture) {
	return {
		version: 1,
		generated: fixture.generatedAt,
		sections: [
			{
				key: 'rule-list',
				type: 'entries',
				table: {
					columns: COLUMNS,
					rows: fixture.rules.map((rule) => [
						rule.id,
						rule.title,
						rule.kind,
						rule.result,
						(rule.findings ?? []).length,
						(rule.findings ?? [])
							.map((f) => `${f.path}: ${f.message}`)
							.join('\n'),
						rule.deviation ?? '',
						fixture.ruleset,
						fixture.probedAt ?? '',
					]),
				},
			},
		],
	}
}

const GENERATE_URL = '/gen/apps/openregister/api/reports/generate'
const PROBE_URL = '/gen/apps/openregister/api/v1/registers/7/oas/conformance/probe'

/**
 * Answer the engine's generate route with a report and the probe route with an empty body.
 *
 * @param {Function} current Returns the report the engine answers with
 * @return {void}
 */
function answerWith(current) {
	axios.post.mockImplementation((url) =>
		Promise.resolve({
			data: url === GENERATE_URL ? engineDocument(current()) : {},
		}),
	)
}

/**
 * Let pending promises settle.
 *
 * @return {Promise<void>}
 */
function settle() {
	return new Promise((resolve) => setTimeout(resolve, 0))
}

/**
 * Mount the dialog over register 7.
 *
 * @return {Promise<object>} The wrapper, its report read
 */
async function mountDialog() {
	const wrapper = mount(NlGovConformanceDialog, {
		propsData: { register: { id: 7, title: 'Zaken' } },
	})
	await settle()
	return wrapper
}

beforeEach(() => {
	jest.clearAllMocks()
	getCurrentUser.mockReturnValue({ uid: 'admin', isAdmin: true })
	answerWith(() => report)
})

describe('reportFromDocument', () => {
	it('turns the rule rows of the engine document into the rules the dialog groups', () => {
		const shown = reportFromDocument(
			engineDocument({ ...report, probedAt: '2026-11-25T03:00:00Z' }),
		)

		expect(shown.ruleset).toBe('2.2.1')
		expect(shown.generatedAt).toBe('not a date')
		expect(shown.probedAt).toBe('2026-11-25T03:00:00Z')
		expect(shown.rules).toHaveLength(6)
		expect(shown.rules[0]).toMatchObject({
			id: '/core/semver',
			kind: 'document',
			result: 'fail',
			findings: [{ message: 'info.version: "1.0" is not a semantic version' }],
		})
		expect(shown.rules[2].deviation).toBe('The version is negotiated by header')
		expect(shown.rules[1].deviation).toBeNull()
	})

	it('shows an empty report for a document without the rule list', () => {
		expect(reportFromDocument({ sections: [] })).toEqual({
			ruleset: '',
			generatedAt: '',
			probedAt: null,
			rules: [],
		})
		expect(reportFromDocument(null).rules).toEqual([])
	})
})

describe('groupRules', () => {
	it('groups the rules in the fixed order, leaving empty groups out', () => {
		const groups = groupRules(report.rules)

		expect(groups.map((group) => group.result)).toEqual(RESULT_ORDER)
		expect(groups[4].rules.map((rule) => rule.id)).toEqual([
			'/core/no-trailing-slash',
			'/core/http-methods',
		])
		expect(
			groupRules([{ id: 'a', result: 'pass' }]).map((group) => group.result),
		).toEqual(['pass'])
	})

	it('gives a rule without findings an empty list and keeps an unknown result last', () => {
		const groups = groupRules([
			{ id: 'x', result: 'later' },
			{ id: 'y', result: 'fail' },
		])

		expect(groups.map((group) => group.result)).toEqual(['fail', 'later'])
		expect(groups[1].rules[0].findings).toEqual([])
		expect(groupRules(null)).toEqual([])
	})

	it('keeps the findings of a rule and groups a rule without a result under an empty result', () => {
		const findings = [{ path: '/a', message: 'm' }]
		const groups = groupRules([
			{ id: 'n' },
			{ id: 'p', result: 'pass', findings },
			{ id: 'q', result: 'pass', findings: 'x' },
		])

		expect(groups.map((group) => group.result)).toEqual(['pass', ''])
		expect(groups[0].rules.map((rule) => rule.findings)).toEqual([findings, []])
		expect(groups[1].rules[0]).toEqual({ id: 'n', findings: [] })
		expect(groupRules('nope')).toEqual([])
	})
})

describe('NlGovConformanceDialog', () => {
	it('reads the register report and renders it grouped by result', async () => {
		const wrapper = await mountDialog()

		expect(axios.post).toHaveBeenCalledWith(GENERATE_URL, {
			templateId: 'nl-gov-conformance-register-report',
			format: 'json',
			year: new Date().getFullYear(),
			fresh: false,
			parameters: { register: '7' },
		})
		expect(wrapper.find('h2').text()).toBe('Dutch API design rules for Zaken')
		const headings = wrapper
			.findAll('.or-nlgov__heading')
			.map((heading) => heading.text())
		expect(headings).toEqual([
			'Failed (1)',
			'Deviations (1)',
			'Check by hand (1)',
			'Not probed yet (1)',
			'Passed (2)',
		])
		expect(wrapper.find('[data-testid="nlgov-group-fail"]').text()).toContain(
			'info.version: "1.0" is not a semantic version',
		)
		expect(
			wrapper.find('[data-testid="nlgov-group-deviation"]').text(),
		).toContain('Deviation: The version is negotiated by header')
		expect(wrapper.find('[data-testid="nlgov-meta"]').text()).toBe(
			'Ruleset 2.2.1, generated not a date.',
		)
	})

	it('shows the probe button to an administrator and shows the probed report', async () => {
		const probed = {
			...report,
			probedAt: '2026-11-25T03:00:00Z',
			rules: [
				{
					id: '/core/version-header',
					title: 'Version header',
					kind: 'response',
					result: 'fail',
					findings: [
						{
							path: 'API-Version',
							message: '"1" is not a full version',
						},
					],
				},
			],
		}
		let current = report
		answerWith(() => current)
		const wrapper = await mountDialog()
		current = probed

		await wrapper.find('[data-testid="nlgov-probe"]').trigger('click')
		await settle()

		expect(axios.post).toHaveBeenCalledWith(PROBE_URL)
		expect(axios.post).toHaveBeenLastCalledWith(
			GENERATE_URL,
			expect.objectContaining({ fresh: true }),
		)
		expect(wrapper.find('[data-testid="nlgov-group-fail"]').text()).toContain(
			'/core/version-header',
		)
		expect(wrapper.find('[data-testid="nlgov-group-fail"]').text()).toContain(
			'"1" is not a full version',
		)
		expect(wrapper.find('[data-testid="nlgov-meta"]').text()).toContain(
			'Responses probed',
		)
	})

	it('hides the probe button from anyone else', async () => {
		getCurrentUser.mockReturnValue({ uid: 'caseworker', isAdmin: false })
		const wrapper = await mountDialog()

		expect(wrapper.find('[data-testid="nlgov-probe"]').exists()).toBe(false)
		expect(wrapper.findAll('.or-nlgov__rule')).toHaveLength(6)
	})

	it('says the report could not be read and shows no rules', async () => {
		axios.post.mockRejectedValue(new Error('503'))
		const wrapper = await mountDialog()

		expect(wrapper.find('.note').text()).toBe(
			'The conformance report could not be read.',
		)
		expect(wrapper.findAll('.or-nlgov__rule')).toHaveLength(0)
	})

	it('keeps the report when a probe fails and says so', async () => {
		const wrapper = await mountDialog()
		axios.post.mockRejectedValue(new Error('403'))

		await wrapper.find('[data-testid="nlgov-probe"]').trigger('click')
		await settle()

		expect(wrapper.find('.note').text()).toBe(
			'The responses could not be probed.',
		)
		expect(wrapper.findAll('.or-nlgov__rule')).toHaveLength(6)
	})

	it('closes on its button and when the dialog is dismissed', async () => {
		const wrapper = await mountDialog()

		const buttons = wrapper.findAll('button')
		await buttons[buttons.length - 1].trigger('click')
		wrapper.vm.onOpenChange(true)
		wrapper.vm.onOpenChange(false)

		expect(wrapper.emitted('close')).toHaveLength(2)
	})
})
