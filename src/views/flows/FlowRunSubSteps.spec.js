/*!
 * The run page shows the sub-steps of a step as nested rows, a page at a time,
 * and counts what the run log left out.
 *
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { mount } from '@vue/test-utils'
import FlowRunSubSteps from './FlowRunSubSteps.vue'
import {
	anySubStepFailed,
	subStepCounts,
	subStepsByNode,
} from './flowRunSubSteps.js'

jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	t: (app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
	translate: (app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
	getCanonicalLocale: () => 'en-GB',
	getLanguage: () => 'en',
}))

/**
 * A page sub-step.
 *
 * @param {number} number The page number.
 * @param {object} extra Fields to add.
 * @return {object} The sub-step.
 */
function page(number, extra = {}) {
	return {
		name: `Page ${number}`,
		status: 'completed',
		durationMs: 12,
		counts: { objects: 50 },
		...extra,
	}
}

describe('FlowRunSubSteps', () => {
	it('renders sub-steps with their children nested under them', () => {
		const wrapper = mount(FlowRunSubSteps, {
			props: {
				substeps: [
					page(1, {
						substeps: [
							{
								name: 'GET /issues?page=1',
								status: 'completed',
								counts: { objects: 50 },
							},
						],
					}),
					page(2, {
						status: 'failed',
						error: 'HTTP 502',
						substeps: [
							{
								name: 'GET /issues?page=2',
								status: 'failed',
								error: 'HTTP 502',
							},
						],
					}),
				],
			},
		})

		const lists = wrapper.findAll('[data-testid="run-substeps"]')
		expect(lists).toHaveLength(3)
		const top = wrapper.findAll('.runSubSteps__list')[0]
		const topRows = top.element.querySelectorAll(
			':scope > [data-testid="run-substep"]',
		)
		expect(topRows).toHaveLength(2)
		expect(topRows[0].querySelector('.runSubSteps__name').textContent).toBe(
			'Page 1',
		)
		expect(
			topRows[0].querySelector('.runSubSteps--nested .runSubSteps__name')
				.textContent,
		).toBe('GET /issues?page=1')
		expect(topRows[1].classList.contains('runSubSteps__row--failed')).toBe(true)
		expect(topRows[1].querySelector('.runSubSteps__status').textContent).toBe(
			'failed',
		)
		expect(
			topRows[1].querySelector('.runSubSteps__error').textContent.trim(),
		).toBe('HTTP 502')
		expect(wrapper.text()).toContain('objects: 50')
	})

	it('shows a page of rows at a time and pages on through "show more"', async () => {
		const substeps = Array.from({ length: 45 }, (_, index) => page(index + 1))
		const wrapper = mount(FlowRunSubSteps, { props: { substeps, pageSize: 20 } })

		expect(wrapper.findAll('[data-testid="run-substep"]')).toHaveLength(20)
		const more = wrapper.find('[data-testid="run-substeps-more"]')
		expect(more.text()).toContain('Load more')
		expect(more.text()).toContain('and 25 more')

		await more.trigger('click')
		expect(wrapper.findAll('[data-testid="run-substep"]')).toHaveLength(40)
		expect(wrapper.find('[data-testid="run-substeps-more"]').text()).toContain(
			'and 5 more',
		)

		await wrapper.find('[data-testid="run-substeps-more"]').trigger('click')
		expect(wrapper.findAll('[data-testid="run-substep"]')).toHaveLength(45)
		expect(wrapper.find('[data-testid="run-substeps-more"]').exists()).toBe(
			false,
		)
	})

	it('counts what the run log left out, failures named', () => {
		const wrapper = mount(FlowRunSubSteps, {
			props: { substeps: [page(1)], omitted: { count: 12, failed: 2 } },
		})

		expect(wrapper.find('[data-testid="run-substeps-omitted"]').text()).toBe(
			'12 more were not kept in the run log, 2 of them failed.',
		)
	})

	it('shows a child list for a sub-step whose children were all left out', () => {
		const wrapper = mount(FlowRunSubSteps, {
			props: {
				substeps: [page(1, { substepsOmitted: { count: 3, failed: 0 } })],
			},
		})

		expect(
			wrapper
				.find('.runSubSteps--nested [data-testid="run-substeps-omitted"]')
				.text(),
		).toBe('3 more were not kept in the run log, 0 of them failed.')
	})
})

describe('flowRunSubSteps helpers', () => {
	it('collects the sub-steps of every log entry of a step, in log order', () => {
		const run = {
			log: [
				{
					transition: 'fetch',
					report: {
						substeps: [page(1)],
						substepsOmitted: { count: 2, failed: 1 },
					},
				},
				{ transition: 'write', report: { lines: [] } },
				{
					transition: 'fetch',
					report: {
						substeps: [page(2)],
						substepsOmitted: { count: 1, failed: 0 },
					},
				},
				{ transition: 'other' },
			],
		}

		const byNode = subStepsByNode(run)

		expect([...byNode.keys()]).toEqual(['fetch'])
		expect(byNode.get('fetch').substeps.map((substep) => substep.name)).toEqual([
			'Page 1',
			'Page 2',
		])
		expect(byNode.get('fetch').omitted).toEqual({ count: 3, failed: 1 })
	})

	it('reads no sub-steps from a run without a log', () => {
		expect(subStepsByNode(null).size).toBe(0)
		expect(subStepsByNode({ log: 'not a list' }).size).toBe(0)
	})

	it('finds a failure at any depth', () => {
		expect(anySubStepFailed([page(1)])).toBe(false)
		expect(
			anySubStepFailed([
				page(1, { substeps: [{ name: 'x', status: 'failed' }] }),
			]),
		).toBe(true)
		expect(
			anySubStepFailed([
				page(1, { substepsOmitted: { count: 1, failed: 1 } }),
			]),
		).toBe(true)
	})

	it('names each count', () => {
		expect(subStepCounts({ counts: { objects: 3, items: 1 } })).toEqual([
			'objects: 3',
			'items: 1',
		])
		expect(subStepCounts({})).toEqual([])
	})
})
