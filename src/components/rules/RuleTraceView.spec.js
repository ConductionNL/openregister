/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import RuleTraceView from './RuleTraceView.vue'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const verdicts = [
	{ verdict: 'fired', description: 'The condition held.' },
	{ verdict: 'skipped', description: 'The condition did not hold.' },
]

describe('RuleTraceView', () => {
	it('shows the verdict with its published sentence, the deciding operand and the message', () => {
		const wrapper = mount(RuleTraceView, {
			props: {
				verdicts,
				trace: {
					verdict: 'skipped',
					operand: 'status',
					operandValue: 'closed',
					message: 'Status is closed',
				},
			},
		})
		const dts = wrapper.findAll('dt').map((d) => d.text())
		expect(dts).toEqual(['Verdict', 'What decided it', 'Message'])
		expect(wrapper.find('strong').text()).toBe('skipped')
		expect(wrapper.find('.verdictSentence').text()).toBe(
			'The condition did not hold.',
		)
		expect(wrapper.find('.operandValue').text()).toBe('read as closed')
		expect(wrapper.find('.muted').exists()).toBe(false)
	})

	it('leaves out the sentence for a verdict the vocabulary does not carry', () => {
		const wrapper = mount(RuleTraceView, {
			props: { verdicts, trace: { verdict: 'errored' } },
		})
		expect(wrapper.find('.verdictSentence').exists()).toBe(false)
		expect(wrapper.findAll('dt').map((d) => d.text())).toEqual(['Verdict'])
	})

	it('says out loud that a non-firing rule named no operand', () => {
		const wrapper = mount(RuleTraceView, {
			props: { trace: { verdict: 'skipped' } },
		})
		expect(wrapper.find('.muted').text()).toContain(
			'This rule names no single operand.',
		)
	})

	it('says nothing about the operand when the rule fired', () => {
		expect(
			mount(RuleTraceView, { props: { trace: { verdict: 'fired' } } })
				.find('.muted')
				.exists(),
		).toBe(false)
	})
})
