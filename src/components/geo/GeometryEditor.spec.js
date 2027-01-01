/*!
 * The record form's geometry editor: the map with its draw control, the JSON
 * text fallback, what is emitted, and how the map follows the value.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { flushPromises, mount } from '@vue/test-utils'
import GeometryEditor from './GeometryEditor.vue'
import { loadLeaflet } from '../../services/geo/leaflet.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		vars ? text.replace('{reason}', vars.reason) : text,
}))
jest.mock('@nextcloud/vue', () => ({
	NcTextArea: {
		name: 'NcTextArea',
		props: ['modelValue', 'error', 'helperText', 'label', 'resize'],
		template: '<textarea />',
	},
}))
jest.mock('../../services/geo/leaflet.js', () => ({ loadLeaflet: jest.fn() }))

const POINT = { type: 'Point', coordinates: [5.1, 52.1] }

/**
 * A stand-in for Leaflet that records what the editor asks of it.
 *
 * @param {object} options What the stand-in offers
 * @param {boolean} options.draw Whether the draw plugin is loaded
 * @param {boolean} options.validBounds Whether the drawn shapes have bounds
 * @param {boolean} options.unreadable Whether geoJSON refuses the value
 * @return {object} The stand-in, with its map and drawn group
 */
function fakeLeaflet({ draw = true, validBounds = true, unreadable = false } = {}) {
	const handlers = {}
	const map = {
		setView: jest.fn(() => map),
		addControl: jest.fn(),
		on: jest.fn((event, handler) => {
			handlers[event] = handler
		}),
		fitBounds: jest.fn(),
		remove: jest.fn(),
	}
	const group = {
		shapes: [],
		addTo: () => group,
		clearLayers: jest.fn(() => {
			group.shapes = []
		}),
		addLayer: (shape) => group.shapes.push(shape),
		getBounds: () => ({ isValid: () => validBounds }),
	}
	const L = {
		map: jest.fn(() => map),
		tileLayer: jest.fn(() => ({ addTo: jest.fn() })),
		FeatureGroup: function FeatureGroup() {
			return group
		},
		geoJSON: jest.fn((value) => {
			if (unreadable) {
				throw new Error('Invalid GeoJSON object.')
			}
			return { eachLayer: (each) => each({ geometry: value }) }
		}),
		Draw: { Event: { CREATED: 'draw:created', DELETED: 'draw:deleted' } },
	}
	if (draw) {
		L.Control = {
			Draw: jest.fn(function Draw(options) {
				this.options = options
			}),
		}
	}
	return { L, map, group, handlers }
}

/**
 * Mount the editor once Leaflet resolves.
 *
 * @param {object} props The props
 * @param {object|null} leaflet The stand-in, or null when Leaflet fails to load
 * @return {Promise<object>} The wrapper
 */
async function editor(props = {}, leaflet = fakeLeaflet()) {
	if (leaflet === null) {
		loadLeaflet.mockRejectedValue(new Error('offline'))
	} else {
		loadLeaflet.mockResolvedValue(leaflet.L)
	}
	const wrapper = mount(GeometryEditor, { props: { label: 'Location', ...props } })
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	loadLeaflet.mockReset()
})

describe('GeometryEditor', () => {
	it('creates the map with a draw control for the property format and shows the value', async () => {
		const leaflet = fakeLeaflet()
		await editor({ value: POINT, geoType: 'geo:point' }, leaflet)

		expect(leaflet.map.setView).toHaveBeenCalledWith([52.1, 5.3], 7)
		expect(leaflet.L.tileLayer).toHaveBeenCalledWith(
			expect.any(String),
			expect.objectContaining({ maxZoom: 19 }),
		)
		const control = leaflet.map.addControl.mock.calls[0][0]
		expect(control.options.draw).toEqual({
			marker: true,
			polyline: false,
			polygon: false,
			rectangle: false,
			circle: false,
			circlemarker: false,
		})
		expect(control.options.edit).toEqual({ featureGroup: leaflet.group })
		expect(Object.keys(leaflet.handlers)).toEqual([
			'draw:created',
			'draw:deleted',
		])
		expect(leaflet.group.shapes).toEqual([{ geometry: POINT }])
		expect(leaflet.map.fitBounds).toHaveBeenCalledWith(expect.anything(), {
			padding: [24, 24],
			maxZoom: 16,
		})
	})

	it('creates a map without a draw control when the plugin is missing', async () => {
		const leaflet = fakeLeaflet({ draw: false })
		await editor({ value: POINT }, leaflet)

		expect(leaflet.map.addControl).not.toHaveBeenCalled()
		expect(leaflet.map.on).not.toHaveBeenCalled()
		expect(leaflet.group.shapes).toEqual([{ geometry: POINT }])
	})

	it('still edits the JSON text when Leaflet does not load', async () => {
		const wrapper = await editor({}, null)

		wrapper.vm.onText(JSON.stringify(POINT))

		expect(wrapper.emitted('input')).toEqual([[POINT]])
		expect(wrapper.vm.map).toBeNull()
	})

	it('emits valid JSON text and names the reason for invalid text', async () => {
		const leaflet = fakeLeaflet()
		const wrapper = await editor({}, leaflet)

		wrapper.vm.onText('{"type": ')
		expect(wrapper.vm.error).toMatch(/^That is not valid JSON: /)
		expect(wrapper.emitted('input')).toBeUndefined()

		wrapper.vm.onText(JSON.stringify(POINT))
		expect(wrapper.vm.error).toBe('')
		expect(wrapper.emitted('input')).toEqual([[POINT]])
		expect(leaflet.group.shapes).toEqual([{ geometry: POINT }])
	})

	it('writes a drawn shape as the value and clears it when deleted', async () => {
		const leaflet = fakeLeaflet()
		const wrapper = await editor({ geoType: 'geo:point' }, leaflet)

		leaflet.handlers['draw:created']({
			layer: { toGeoJSON: () => ({ type: 'Feature', geometry: POINT }) },
		})
		expect(wrapper.emitted('input')).toEqual([[POINT]])
		expect(JSON.parse(wrapper.vm.text)).toEqual(POINT)

		leaflet.handlers['draw:created']({ layer: {} })
		expect(wrapper.emitted('input')).toHaveLength(1)

		leaflet.handlers['draw:deleted']()
		expect(wrapper.emitted('input')[1]).toEqual([null])
		expect(wrapper.vm.text).toBe('')
	})

	it('leaves the map empty for an empty value and unfitted for empty bounds', async () => {
		const empty = fakeLeaflet()
		await editor({ value: null }, empty)
		expect(empty.group.clearLayers).toHaveBeenCalled()
		expect(empty.L.geoJSON).not.toHaveBeenCalled()

		const unbounded = fakeLeaflet({ validBounds: false })
		await editor({ value: POINT }, unbounded)
		expect(unbounded.group.shapes).toHaveLength(1)
		expect(unbounded.map.fitBounds).not.toHaveBeenCalled()
	})

	it('keeps the text when Leaflet cannot draw the value', async () => {
		const leaflet = fakeLeaflet({ unreadable: true })
		const wrapper = await editor({ value: { type: 'Nonsense' } }, leaflet)

		expect(leaflet.map.fitBounds).not.toHaveBeenCalled()
		expect(JSON.parse(wrapper.vm.text)).toEqual({ type: 'Nonsense' })
	})

	it('follows a new value from outside and removes the map on unmount', async () => {
		const leaflet = fakeLeaflet()
		const wrapper = await editor({ value: null }, leaflet)

		await wrapper.setProps({ value: POINT })
		expect(JSON.parse(wrapper.vm.text)).toEqual(POINT)
		expect(leaflet.group.shapes).toEqual([{ geometry: POINT }])

		wrapper.unmount()
		expect(leaflet.map.remove).toHaveBeenCalled()
	})
})
