/**
 * How the map view drives Leaflet: the map, its markers, the fit to their
 * bounds and the optional draw control.
 *
 * @spec exclude Unit test of the map view's Leaflet calls.
 */
import MapView from './MapView.vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, many) => many,
}))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('../../services/geo/leaflet.js', () => ({ loadLeaflet: jest.fn() }))

/**
 * A chainable Leaflet layer stub that records its calls.
 *
 * @param {Array} log The call log.
 * @param {string} name The layer name in the log.
 * @return {object} The stub.
 */
function layerStub(log, name) {
	const layer = {}
	for (const method of ['addTo', 'bindTooltip', 'on', 'clearLayers', 'addLayer']) {
		layer[method] = jest.fn((...args) => {
			log.push([name, method, ...args])
			return layer
		})
	}
	return layer
}

/**
 * A Leaflet stub with a map, layer groups, circle markers and, optionally, the draw plugin.
 *
 * @param {boolean} withDraw Whether the draw plugin is loaded.
 * @return {object} The stub, with its call log and map.
 */
function leafletStub(withDraw) {
	const log = []
	const handlers = {}
	const map = {
		setView: jest.fn(() => map),
		addControl: jest.fn((control) =>
			log.push(['map', 'addControl', control.options]),
		),
		on: jest.fn((event, handler) => {
			handlers[event] = handler
		}),
		fitBounds: jest.fn((...args) => log.push(['map', 'fitBounds', ...args])),
		removeLayer: jest.fn(),
	}
	const L = {
		map: jest.fn(() => map),
		layerGroup: jest.fn(() => layerStub(log, 'markers')),
		tileLayer: jest.fn(() => layerStub(log, 'tiles')),
		circleMarker: jest.fn((point, options) => {
			log.push(['circleMarker', point, options])
			return layerStub(log, 'marker')
		}),
		FeatureGroup: function () {
			return layerStub(log, 'drawn')
		},
	}
	if (withDraw) {
		L.Control = {
			Draw: function (options) {
				this.options = options
			},
		}
		L.Draw = { Event: { CREATED: 'draw:created', DELETED: 'draw:deleted' } }
	}
	return { L, log, map, handlers }
}

/**
 * A view context with every method bound and the given state.
 *
 * @param {object} state The data, props and computed values.
 * @return {object} The context.
 */
function view(state) {
	const vm = {
		baseLayers: MapView.data.call({}).baseLayers,
		activeLayer: MapView.data.call({}).activeLayer,
		map: null,
		tiles: null,
		markerLayer: null,
		drawnLayer: null,
		hasArea: false,
		$refs: { mapContainer: {} },
		$emit: jest.fn(),
		...state,
	}
	for (const [name, method] of Object.entries(MapView.methods)) {
		vm[name] = method.bind(vm)
	}
	return vm
}

const MARKERS = [
	{ lat: 52, lon: 5, title: 'One', properties: { id: 1 } },
	{ lat: 53, lon: 6, title: 'Two', properties: { id: 2 } },
]
const BOUNDS = { south: 52, west: 5, north: 53, east: 6 }

describe('MapView map', () => {
	it('creates nothing without Leaflet, a container, or twice', () => {
		const { L } = leafletStub(false)
		view({ leaflet: null }).createMap()
		view({ leaflet: L, $refs: {} }).createMap()
		view({ leaflet: L, map: {} }).createMap()
		expect(L.map).not.toHaveBeenCalled()
	})

	it('draws a circle marker per record, emits a clicked record and fits the bounds', () => {
		const { L, log, map } = leafletStub(false)
		const vm = view({
			leaflet: L,
			markers: MARKERS,
			bounds: BOUNDS,
			drawable: true,
		})
		vm.createMap()
		expect(map.setView).toHaveBeenCalledWith([52.1, 5.3], 7)
		const circles = log.filter(([kind]) => kind === 'circleMarker')
		expect(circles.map(([, point]) => point)).toEqual([
			[52, 5],
			[53, 6],
		])
		expect(circles[0][2]).toMatchObject({ radius: 7, fillOpacity: 0.8 })
		expect(
			log
				.filter(([, method]) => method === 'bindTooltip')
				.map(([, , title]) => title),
		).toEqual(['One', 'Two'])
		const click = log.find(
			([name, method]) => name === 'marker' && method === 'on',
		)
		click[3]()
		expect(vm.$emit).toHaveBeenCalledWith('objectClick', { id: 1 })
		expect(map.fitBounds).toHaveBeenCalledWith(
			[
				[52, 5],
				[53, 6],
			],
			{ padding: [24, 24], maxZoom: 16 },
		)
		// No draw plugin: no control.
		expect(map.addControl).not.toHaveBeenCalled()
		expect(vm.drawnLayer).toBeNull()
	})

	it('clears the old markers and does not fit without bounds', () => {
		const { L, log, map } = leafletStub(false)
		const vm = view({ leaflet: L, markers: [], bounds: null })
		vm.createMap()
		expect(
			log.some(
				([name, method]) => name === 'markers' && method === 'clearLayers',
			),
		).toBe(true)
		expect(map.fitBounds).not.toHaveBeenCalled()
		view({ leaflet: L, markers: MARKERS, bounds: BOUNDS }).renderMarkers()
		expect(L.circleMarker).not.toHaveBeenCalled()
	})

	it('adds the draw control only when drawable and follows its events', () => {
		const plain = leafletStub(true)
		view({
			leaflet: plain.L,
			markers: [],
			bounds: null,
			drawable: false,
		}).createMap()
		expect(plain.map.addControl).not.toHaveBeenCalled()

		const { L, map, handlers, log } = leafletStub(true)
		const vm = view({ leaflet: L, markers: [], bounds: null, drawable: true })
		vm.createMap()
		expect(map.addControl).toHaveBeenCalledTimes(1)
		const [[, , options]] = log.filter(([, method]) => method === 'addControl')
		expect(options.draw).toEqual({
			polygon: true,
			rectangle: true,
			polyline: false,
			circle: false,
			circlemarker: false,
			marker: false,
		})
		expect(options.edit.featureGroup).toBe(vm.drawnLayer)
		handlers['draw:deleted']()
		expect(vm.$emit).toHaveBeenCalledWith('areaCleared')
		expect(Object.keys(handlers)).toEqual(['draw:created', 'draw:deleted'])
	})
})
