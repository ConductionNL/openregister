/*!
 * BulkTransitionDialog: the transitions offered over a selection, and the bulk
 * job it starts as a preview.
 *
 * @spec exclude Unit tests of the bulk transition dialog.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import BulkTransitionDialog, {
	filledInputs,
	refusalOf,
	toTransition,
	transitionsOf,
} from './BulkTransitionDialog.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: (path) => path,
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (app, text) => text,
}))
jest.mock('@conduction/nextcloud-vue', () => ({
	__esModule: true,
	CnBulkJobProgress: {
		name: 'CnBulkJobProgress',
		props: ['job'],
		template: '<div data-stub="job">{{ job.id }}</div>',
	},
	// The dialog shell hands everything to the NcDialog stand-in below.
	CnDialog: {
		name: 'CnDialog',
		inheritAttrs: false,
		render() {
			return require('vue').h(
				require('@nextcloud/vue').NcDialog,
				this.$attrs,
				this.$slots,
			)
		},
	},
}))
jest.mock('@nextcloud/vue', () => {
	const { h } = require('vue')
	const pass = (name, tag = 'div') => ({
		name,
		inheritAttrs: true,
		render() {
			return h(tag, this.$attrs, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	})
	return {
		__esModule: true,
		NcDialog: pass('NcDialog'),
		NcLoadingIcon: pass('NcLoadingIcon', 'span'),
		NcButton: {
			name: 'NcButton',
			props: ['disabled'],
			emits: ['click'],
			render() {
				return h(
					'button',
					{
						...this.$attrs,
						disabled: !!this.disabled,
						onClick: () => this.$emit('click'),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcSelect: {
			name: 'NcSelect',
			props: ['modelValue', 'options'],
			emits: ['update:modelValue'],
			render() {
				return h('select', this.$attrs)
			},
		},
		NcTextField: {
			name: 'NcTextField',
			props: ['modelValue', 'label'],
			emits: ['update:modelValue'],
			render() {
				return h('input', {
					...this.$attrs,
					value: this.modelValue,
					onInput: (e) => this.$emit('update:modelValue', e.target.value),
				})
			},
		},
	}
})

const START = {
	key: 'start',
	kind: 'transition',
	label: 'Start',
	inputs: { type: 'object', properties: {} },
}
const CLOSE = {
	key: 'close',
	kind: 'transition',
	label: 'Close',
	inputs: {
		type: 'object',
		properties: { reden: { type: 'string', title: 'Reden' } },
	},
}

beforeEach(() => jest.clearAllMocks())

describe('transitionsOf', () => {
	it('lists each transition once, leaving other kinds of action out', () => {
		const list = transitionsOf([
			[START, { key: 'publish', kind: 'flow' }],
			[START, CLOSE],
			null,
		])
		expect(list.map((a) => a.key)).toEqual(['start', 'close'])
	})
})

describe('toTransition', () => {
	it('falls back to the key for the label and to no inputs', () => {
		expect(toTransition({ key: 5 })).toEqual({
			key: '5',
			label: '5',
			inputs: {},
		})
	})
})

describe('filledInputs', () => {
	it('keeps only the declared inputs that were filled in', () => {
		const inputs = [{ key: 'a' }, { key: 'b' }, { key: 'c' }]
		expect(filledInputs(inputs, { a: 'x', b: '', d: 'y' })).toEqual({ a: 'x' })
	})
})

describe('refusalOf', () => {
	it('prefers the server message, then its error, then the error message', () => {
		expect(
			refusalOf({
				response: { data: { message: 'm', error: 'e' } },
				message: 'x',
			}),
		).toBe('m')
		expect(refusalOf({ response: { data: { error: 'e' } }, message: 'x' })).toBe(
			'e',
		)
		expect(refusalOf({ message: 'x' })).toBe('x')
		expect(refusalOf(undefined)).toBe('')
	})
})

describe('BulkTransitionDialog', () => {
	/**
	 * Mount over three records whose action lists the stub answers.
	 *
	 * @param {Array<object>} actions The actions every record lists.
	 * @return {Promise<object>} The wrapper.
	 */
	async function dialogWith(actions) {
		axios.get.mockResolvedValue({ data: { actions } })
		const wrapper = mount(BulkTransitionDialog, {
			props: { register: 3, schema: 7, ids: ['a', 'b', 'c'] },
		})
		await flushPromises()
		return wrapper
	}

	it('asks each selected record for its actions', async () => {
		await dialogWith([START])
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/3/7/a/actions',
		)
		expect(axios.get).toHaveBeenCalledTimes(3)
	})

	it('says so when no selected record can change status', async () => {
		const wrapper = await dialogWith([])
		expect(wrapper.find('[data-testid="bulk-transition-none"]').exists()).toBe(
			true,
		)
		expect(
			wrapper
				.find('[data-testid="bulk-transition-preview"]')
				.attributes('disabled'),
		).toBeDefined()
	})

	it('starts an openregister:transition job over the selection as a preview', async () => {
		const wrapper = await dialogWith([START])
		axios.post.mockResolvedValue({ data: { id: 'job-1', state: 'previewed' } })

		await wrapper
			.find('[data-testid="bulk-transition-preview"]')
			.trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith('/apps/openregister/api/bulk-jobs', {
			action: 'openregister:transition',
			parameters: { action: 'start', data: {} },
			selection: { ids: ['a', 'b', 'c'] },
			register: 3,
			schema: 7,
		})
		expect(wrapper.find('[data-stub="job"]').text()).toBe('job-1')
	})

	it('sends the declared inputs of the picked action', async () => {
		const wrapper = await dialogWith([START, CLOSE])
		wrapper.vm.picked = wrapper.vm.actions[1]
		await flushPromises()
		await wrapper
			.find('[data-testid="bulk-transition-input-reden"]')
			.setValue('Afgehandeld')
		axios.post.mockResolvedValue({ data: { id: 'job-2' } })

		await wrapper
			.find('[data-testid="bulk-transition-preview"]')
			.trigger('click')
		await flushPromises()

		expect(axios.post.mock.calls[0][1].parameters).toEqual({
			action: 'close',
			data: { reden: 'Afgehandeld' },
		})
	})

	it('does not start a job while no action is picked', async () => {
		const wrapper = await dialogWith([START, CLOSE])
		await wrapper.vm.preview()
		expect(axios.post).not.toHaveBeenCalled()
	})

	it('shows a refused job in the server words and stays on the form', async () => {
		const wrapper = await dialogWith([START])
		axios.post.mockRejectedValue({
			response: {
				data: { error: 'The selection holds more than one schema.' },
			},
		})

		await wrapper
			.find('[data-testid="bulk-transition-preview"]')
			.trigger('click')
		await flushPromises()

		expect(wrapper.find('[data-testid="bulk-transition-refusal"]').text()).toBe(
			'The selection holds more than one schema.',
		)
		expect(wrapper.find('[data-stub="job"]').exists()).toBe(false)
	})
})
