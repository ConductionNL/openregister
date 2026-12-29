/*!
 * TokensSection: lists the signed-in user's app passwords that carry a grant
 * and opens the grant editor on one, or to find one.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import TokensSection from './TokensSection.vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one) => one,
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), put: jest.fn(), delete: jest.fn() },
}))
jest.mock('@nextcloud/vue', () => {
	const { h } = require('vue')
	const button = {
		name: 'NcButton',
		props: { disabled: Boolean, variant: String, type: String },
		emits: ['click'],
		render() {
			return h(
				'button',
				{
					class: 'nc-button',
					type: this.type || 'button',
					'data-variant': this.variant,
					disabled: this.disabled,
					onClick: () => this.$emit('click'),
				},
				this.$slots.default?.(),
			)
		},
	}
	return { __esModule: true, NcButton: button }
})
jest.mock('../../../modals/account/TokenGrantModal.vue', () => {
	const { h } = require('vue')
	return {
		__esModule: true,
		default: {
			name: 'TokenGrantModal',
			props: { granted: Object },
			emits: ['close', 'saved'],
			render() {
				return h('div', {
					class: 'grant-modal',
					'data-token': this.granted ? this.granted.tokenId : '',
				})
			},
		},
	}
})

const GRANTS = '/index.php/apps/openregister/api/v1/tokens/grants'

describe('TokensSection', () => {
	beforeEach(() => jest.clearAllMocks())

	it('reads only the granted app passwords, nothing under /user/me', async () => {
		axios.get.mockResolvedValue({ data: { results: [] } })
		mount(TokensSection)
		await flushPromises()
		expect(axios.get.mock.calls.map(([url]) => url)).toEqual([GRANTS])
	})

	it('formats an empty date as an empty string', async () => {
		axios.get.mockResolvedValue({ data: { results: [] } })
		const wrapper = mount(TokensSection)
		await flushPromises()
		expect(wrapper.vm.formatDate('')).toBe('')
		expect(wrapper.vm.formatDate(null)).toBe('')
	})

	describe('scoped app passwords', () => {
		const granted = [
			{
				tokenId: '42',
				label: 'Supplier sync',
				grant: {
					verbs: ['read', 'update'],
					expiresAt: '2027-03-01T23:59:59+00:00',
				},
			},
			{ tokenId: '7', label: null, grant: { verbs: ['read'] } },
		]

		/**
		 * Mount with the granted-token list answering.
		 *
		 * @return {Promise<object>} The wrapper.
		 */
		async function mountGranted() {
			axios.get.mockImplementation((url) =>
				Promise.resolve({
					data: url === GRANTS ? { results: granted } : {},
				}),
			)
			const wrapper = mount(TokensSection)
			await flushPromises()
			return wrapper
		}

		it('lists the granted app passwords with their actions and end date', async () => {
			const wrapper = await mountGranted()
			const rows = wrapper.findAll('.tokens-section__granted')
			expect(rows).toHaveLength(2)
			expect(rows[0].find('strong').text()).toBe('Supplier sync')
			expect(rows[0].find('.tokens-section__preview').text()).toBe(
				'read, update',
			)
			expect(rows[0].find('.tokens-section__expires').text()).toContain(
				new Date('2027-03-01T23:59:59+00:00').toLocaleDateString(),
			)
			expect(rows[1].find('strong').text()).toBe('App password 7')
			expect(rows[1].find('.tokens-section__expires').exists()).toBe(false)
			expect(wrapper.text()).not.toContain(
				'No app password carries a grant yet.',
			)
		})

		it('shows the empty notice when the list cannot be read', async () => {
			axios.get.mockImplementation((url) =>
				url === GRANTS
					? Promise.reject(new Error('down'))
					: Promise.resolve({ data: {} }),
			)
			const wrapper = mount(TokensSection)
			await flushPromises()
			expect(wrapper.text()).toContain('No app password carries a grant yet.')
			// The failed read is not an error line: nothing on the section says error.
			expect(wrapper.findAll('[class*="error"]')).toHaveLength(0)
			expect(wrapper.text()).not.toMatch(/error|could not/i)
		})

		it('opens the editor to find a token, and on a granted one', async () => {
			const wrapper = await mountGranted()
			await wrapper.find('[data-action="scope"]').trigger('click')
			expect(wrapper.find('.grant-modal').attributes('data-token')).toBe('')

			wrapper.findComponent({ name: 'TokenGrantModal' }).vm.$emit('close')
			await wrapper.vm.$nextTick()
			expect(wrapper.find('.grant-modal').exists()).toBe(false)

			await wrapper.find('[data-granted="42"] button').trigger('click')
			expect(wrapper.find('.grant-modal').attributes('data-token')).toBe('42')
		})

		it('closes the editor after a save, says so and reloads the list', async () => {
			const wrapper = await mountGranted()
			await wrapper.find('[data-action="scope"]').trigger('click')
			wrapper
				.findComponent({ name: 'TokenGrantModal' })
				.vm.$emit('saved', 'Grant saved')
			await flushPromises()
			expect(wrapper.find('.grant-modal').exists()).toBe(false)
			expect(wrapper.text()).toContain('Grant saved')
			expect(
				axios.get.mock.calls.filter(([url]) => url === GRANTS),
			).toHaveLength(2)
		})
	})
})
