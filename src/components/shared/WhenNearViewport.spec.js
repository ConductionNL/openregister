/*!
 * WhenNearViewport renders its content once the box nears the viewport,
 * looked at only after the page has loaded.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { mount } from '@vue/test-utils'
import WhenNearViewport from './WhenNearViewport.vue'

/**
 * Mount the component around a marker.
 *
 * @return {object} The wrapper
 */
function mountBox() {
	return mount(WhenNearViewport, {
		props: { height: '200px' },
		slots: { default: '<i class="content" />' },
	})
}

describe('WhenNearViewport', () => {
	let observers
	let idle

	beforeEach(() => {
		observers = []
		idle = []
		global.IntersectionObserver = jest.fn(function (callback, options) {
			this.callback = callback
			this.options = options
			this.observe = jest.fn()
			this.disconnect = jest.fn()
			observers.push(this)
		})
		window.requestIdleCallback = jest.fn((callback) => idle.push(callback))
	})

	afterEach(() => {
		delete global.IntersectionObserver
		delete window.requestIdleCallback
	})

	it('keeps an empty box of the height until the loaded page is idle and the box nears the viewport', async () => {
		const wrapper = mountBox()
		expect(wrapper.find('.content').exists()).toBe(false)
		expect(wrapper.attributes('style')).toContain('min-height: 200px')
		expect(observers).toHaveLength(0)

		idle.forEach((callback) => callback())
		expect(observers).toHaveLength(1)
		expect(observers[0].options).toEqual({ rootMargin: '200px' })
		expect(observers[0].observe).toHaveBeenCalledWith(wrapper.element)

		observers[0].callback([{ isIntersecting: false }])
		await wrapper.vm.$nextTick()
		expect(wrapper.find('.content').exists()).toBe(false)

		observers[0].callback([{ isIntersecting: true }])
		await wrapper.vm.$nextTick()
		expect(wrapper.find('.content').exists()).toBe(true)
		expect(wrapper.attributes('style')).toBeUndefined()
		expect(observers[0].disconnect).toHaveBeenCalled()
	})

	it('waits for the load event while the document still loads', () => {
		const state = jest
			.spyOn(document, 'readyState', 'get')
			.mockReturnValue('interactive')
		mountBox()
		expect(window.requestIdleCallback).not.toHaveBeenCalled()
		window.dispatchEvent(new Event('load'))
		expect(window.requestIdleCallback).toHaveBeenCalledTimes(1)
		state.mockRestore()
	})

	it('falls back to a timeout without requestIdleCallback', () => {
		jest.useFakeTimers()
		delete window.requestIdleCallback
		mountBox()
		expect(observers).toHaveLength(0)
		jest.advanceTimersByTime(200)
		expect(observers).toHaveLength(1)
		jest.useRealTimers()
	})

	it('watches nothing once unmounted before the page settled', () => {
		const wrapper = mountBox()
		wrapper.unmount()
		idle.forEach((callback) => callback())
		expect(observers).toHaveLength(0)
	})

	it('shows the content at once without IntersectionObserver', async () => {
		delete global.IntersectionObserver
		const wrapper = mountBox()
		await wrapper.vm.$nextTick()
		expect(wrapper.find('.content').exists()).toBe(true)
	})
})
