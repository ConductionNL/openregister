/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * geometryValue — what the geometry editor offers to draw and how it reads
 * its JSON text, kept apart from the Leaflet wiring so it is testable.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 */

/** Every shape: what any geometry (or an unknown geo type) may draw. */
const ALL_SHAPES = Object.freeze({ marker: true, polyline: true, polygon: true })

/** The shapes a geo type draws, by lower-cased geo type. */
const SHAPES_BY_TYPE = Object.freeze({
	'geo:point': Object.freeze({ marker: true, polyline: false, polygon: false }),
	'geo:linestring': Object.freeze({
		marker: false,
		polyline: true,
		polygon: false,
	}),
	'geo:polygon': Object.freeze({ marker: false, polyline: false, polygon: true }),
	'geo:multipolygon': Object.freeze({
		marker: false,
		polyline: false,
		polygon: true,
	}),
})

/**
 * The shapes the draw control offers for a property's geo format: a point
 * draws a marker, a line a polyline, a polygon or multipolygon a polygon,
 * and any geometry all three.
 *
 * @param {string|null} geoType The property's geo type, lower-cased.
 * @return {{marker: boolean, polyline: boolean, polygon: boolean}} The shapes.
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 */
export function drawShapes(geoType) {
	const type = String(geoType || '').toLowerCase()
	return {
		...(Object.hasOwn(SHAPES_BY_TYPE, type) ? SHAPES_BY_TYPE[type] : ALL_SHAPES),
	}
}

/**
 * The geometry of a drawn Leaflet layer, shaped for the property: a polygon
 * drawn for a multipolygon property is wrapped as a MultiPolygon.
 *
 * @param {object} layer A drawn Leaflet layer (with `toGeoJSON()`).
 * @param {string|null} geoType The property's geo type, lower-cased.
 * @return {object|null} The GeoJSON geometry, or null.
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 */
export function drawnGeometry(layer, geoType) {
	const geometry = layerGeometry(layer)
	if (!isGeometry(geometry)) {
		return null
	}
	if (
		String(geoType || '').toLowerCase() === 'geo:multipolygon'
		&& geometry.type === 'Polygon'
	) {
		return { type: 'MultiPolygon', coordinates: [geometry.coordinates] }
	}
	return { type: geometry.type, coordinates: geometry.coordinates }
}

/**
 * The GeoJSON a drawn layer gives: the geometry of a Feature, else what the
 * layer returned; null for a layer without `toGeoJSON()`.
 *
 * @param {object} layer A drawn Leaflet layer.
 * @return {object|null} The geometry candidate.
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 */
function layerGeometry(layer) {
	const feature = typeof layer?.toGeoJSON === 'function' ? layer.toGeoJSON() : null
	return feature?.type === 'Feature' ? feature.geometry : feature
}

/**
 * Whether a value has a GeoJSON geometry's shape: a string type and an array of coordinates.
 *
 * @param {object|null} geometry The candidate.
 * @return {boolean} True for a geometry.
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 */
function isGeometry(geometry) {
	return (
		Boolean(geometry)
		&& typeof geometry.type === 'string'
		&& Array.isArray(geometry.coordinates)
	)
}

/**
 * Read the JSON text field: an empty text clears the value, valid JSON
 * becomes the value, anything else is an error with the parser's reason.
 * The server validates the shape on save (REQ-GEOMAP-001).
 *
 * @param {string} text The text.
 * @return {{value: (object|null), error: string}} The value, or the reason it is not one.
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 */
export function parseGeometryText(text) {
	if (String(text || '').trim() === '') {
		return { value: null, error: '' }
	}
	try {
		return objectValue(JSON.parse(text))
	} catch (error) {
		return { value: null, error: error.message }
	}
}

/**
 * A parsed JSON value as the editor's value: a plain object is kept, anything
 * else (a scalar, null, an array) is an error.
 *
 * @param {object|string|number|boolean|null} value The parsed value.
 * @return {{value: (object|null), error: string}} The value, or the reason it is not one.
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
 */
function objectValue(value) {
	return value && typeof value === 'object' && !Array.isArray(value)
		? { value, error: '' }
		: { value: null, error: 'not an object' }
}
