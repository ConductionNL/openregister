/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

/**
 * The register model (`GET /api/registers/{id}/model`) turned into what the
 * diagram draws: canvas nodes and edges, the rows of the table beside it, the
 * per-user saved positions and the SVG download.
 *
 * Everything here is PURE. The canvas never mutates positions (CnGraphCanvas
 * reports changes and the host decides), so the host keeps one positions map,
 * feeds it back through {@link toCanvasNodes} and persists it on drag end.
 *
 * @spec openspec/specs/schema-diagram/spec.md#requirement-the-register-page-draws-the-model
 */
import { layoutFlowNodes } from '@conduction/nextcloud-vue'

/**
 * Above this many schemas a box shows its title only (design: Risks).
 *
 * @type {number}
 */
export const COMPACT_ABOVE = 50

/**
 * Width of a box in the SVG download, in pixels.
 *
 * @type {number}
 */
export const SVG_NODE_WIDTH = 220

/**
 * Height of one text line in the SVG download, in pixels.
 *
 * @type {number}
 */
export const SVG_LINE_HEIGHT = 18

/**
 * The per-user preference key the positions of one register are kept under.
 *
 * The preferences endpoint keeps only `[a-z0-9-]` and 64 characters, so the
 * key is reduced the same way here: a key the server would rewrite is a key
 * the next read would not find.
 *
 * @spec openspec/specs/schema-diagram/spec.md#requirement-the-register-page-draws-the-model
 * @param {string|number} registerId The register id, uuid or slug.
 * @return {string} The preference key.
 */
export function modelLayoutKey(registerId) {
	return `register-model-layout-${String(registerId ?? '').toLowerCase()}`
		.replace(/[^a-z0-9-]/g, '')
		.slice(0, 64)
}

/**
 * Read a stored positions value; anything unreadable is no positions.
 *
 * @spec openspec/specs/schema-diagram/spec.md#requirement-the-register-page-draws-the-model
 * @param {string|null} value The stored JSON.
 * @return {Object<string, {x: number, y: number}>} Positions by node id.
 */
export function parsePositions(value) {
	const positions = {}
	for (const [id, point] of Object.entries(parseJsonObject(value))) {
		if (isPoint(point)) {
			positions[id] = { x: point.x, y: point.y }
		}
	}

	return positions
}

/**
 * Parse a JSON object; anything else (no string, bad JSON, null, an array or a
 * scalar) is an empty object.
 *
 * @param {string|null} value The stored JSON.
 * @return {object} The parsed object.
 */
function parseJsonObject(value) {
	if (typeof value !== 'string' || value === '') {
		return {}
	}

	try {
		const parsed = JSON.parse(value)
		return isPlainObject(parsed) ? parsed : {}
	} catch {
		return {}
	}
}

/**
 * Whether a value is an object and not an array.
 *
 * @param {unknown} value The value.
 * @return {boolean} True for an object.
 */
function isPlainObject(value) {
	return value !== null && typeof value === 'object' && !Array.isArray(value)
}

/**
 * Whether a value is a point with finite coordinates.
 *
 * @param {unknown} point The value.
 * @return {boolean} True for a point.
 */
function isPoint(point) {
	return Number.isFinite(point?.x) && Number.isFinite(point?.y)
}

/**
 * The id of the stand-in node a broken link points at.
 *
 * @param {number} index The edge's index in the model.
 * @return {string} The node id.
 */
function danglingId(index) {
	return `dangling-${index}`
}

/**
 * The `1` or `n` marker of an edge.
 *
 * @param {object} edge A model edge.
 * @return {string} `n` for many, `1` otherwise.
 */
export function cardinalityMarker(edge) {
	return edge?.cardinality === 'many' ? 'n' : '1'
}

/**
 * Canvas nodes: one per schema, one stand-in per broken link, laid out left to
 * right on first open, with every saved position winning over the layout.
 *
 * @spec openspec/specs/schema-diagram/spec.md#requirement-the-register-page-draws-the-model
 * @param {{nodes: Array<object>, edges: Array<object>}} model The register model.
 * @param {Object<string, {x: number, y: number}>} positions Saved positions by node id.
 * @return {Array<object>} Nodes in Vue Flow's shape.
 */
export function toCanvasNodes(model, positions = {}) {
	const schemaNodes = Array.isArray(model?.nodes) ? model.nodes : []
	const edges = Array.isArray(model?.edges) ? model.edges : []
	const compact = schemaNodes.length > COMPACT_ABOVE

	const nodes = schemaNodes.map((node) => ({
		id: String(node.id),
		data: {
			kind: 'schema',
			title: node.title ?? null,
			slug: node.slug ?? null,
			external: node.external === true,
			readable: node.readable !== false,
			properties: compact
				? []
				: Array.isArray(node.properties)
					? node.properties
					: [],
		},
	}))

	edges.forEach((edge, index) => {
		if (edge.dangling === true) {
			nodes.push({
				id: danglingId(index),
				data: {
					kind: 'dangling',
					title: null,
					target: edge.target ?? null,
					properties: [],
				},
			})
		}
	})

	// The layout layers from its start ids: the schemas no link points at.
	// Without them every box lands in the first column.
	const lines = toCanvasEdges(model)
	const pointedAt = new Set(lines.map((line) => line.target))
	const startIds = nodes.map((node) => node.id).filter((id) => !pointedAt.has(id))
	const laidOut = layoutFlowNodes(nodes, lines, startIds)

	return laidOut.map((node) => {
		const saved = positions[node.id]
		const position = saved ? { x: saved.x, y: saved.y } : node.position
		return { id: node.id, data: node.data, position }
	})
}

/**
 * Canvas edges: one per link, a broken one ending at its stand-in node.
 *
 * @spec openspec/specs/schema-diagram/spec.md#requirement-the-register-page-draws-the-model
 * @param {{edges: Array<object>}} model The register model.
 * @return {Array<object>} Edges in Vue Flow's shape.
 */
export function toCanvasEdges(model) {
	const edges = Array.isArray(model?.edges) ? model.edges : []

	return edges.map((edge, index) => ({
		id: `edge-${index}`,
		source: String(edge.from),
		target: edge.dangling === true ? danglingId(index) : String(edge.to),
		data: {
			property: edge.property,
			inverse: edge.inverse ?? null,
			marker: cardinalityMarker(edge),
			declared: edge.source === 'declared',
			dangling: edge.dangling === true,
			animated: false,
		},
	}))
}

/**
 * The table rows: one per link, in model order.
 *
 * `to` is null for a broken link and for a schema the reader may not open;
 * `toState` says which, so the view can name it.
 *
 * @spec openspec/specs/schema-diagram/spec.md#requirement-the-register-page-draws-the-model
 * @param {{nodes: Array<object>, edges: Array<object>}} model The register model.
 * @return {Array<object>} The rows.
 */
export function edgeRows(model) {
	const byId = new Map(
		(Array.isArray(model?.nodes) ? model.nodes : []).map((node) => [
			String(node.id),
			node,
		]),
	)
	const edges = Array.isArray(model?.edges) ? model.edges : []

	return edges.map((edge, index) => ({
		id: `edge-${index}`,
		...fromFields(edge, byId),
		...linkFields(edge),
		...toFields(edge, byId),
	}))
}

/**
 * The row fields of a link's start.
 *
 * @param {object} edge A model edge.
 * @param {Map<string, object>} byId The model's schemas by id.
 * @return {{fromId: string, fromTitle: string}} The fields.
 */
function fromFields(edge, byId) {
	return {
		fromId: String(edge.from),
		fromTitle: byId.get(String(edge.from))?.title ?? String(edge.from),
	}
}

/**
 * The row fields of the link itself.
 *
 * @param {object} edge A model edge.
 * @return {{property: string, marker: string, inverse: string|null, target: string|null}} The fields.
 */
function linkFields(edge) {
	return {
		property: edge.property,
		marker: cardinalityMarker(edge),
		inverse: edge.inverse ?? null,
		target: edge.target ?? null,
	}
}

/**
 * The row fields of a link's end: named only when the reader may open it.
 *
 * @param {object} edge A model edge.
 * @param {Map<string, object>} byId The model's schemas by id.
 * @return {{toId: string|null, toTitle: string|null, toState: string}} The fields.
 */
function toFields(edge, byId) {
	const shown = visibleTarget(edge, byId)

	return {
		toId: shown === null ? null : String(shown.id),
		toTitle: shown === null ? null : schemaName(shown),
		toState: targetState(edge, shown),
	}
}

/**
 * The schema a link ends at, or null for a broken link, a schema the model
 * does not hold and one the reader may not open.
 *
 * @param {object} edge A model edge.
 * @param {Map<string, object>} byId The model's schemas by id.
 * @return {object|null} The schema.
 */
function visibleTarget(edge, byId) {
	if (edge.dangling === true) {
		return null
	}

	const to = byId.get(String(edge.to)) ?? null
	return to !== null && to.readable !== false ? to : null
}

/**
 * A schema's name: its title, else its slug, else its id.
 *
 * @param {object} schema A model node.
 * @return {string} The name.
 */
function schemaName(schema) {
	return schema.title ?? schema.slug ?? String(schema.id)
}

/**
 * What a link's end is: `dangling` for a broken link, `hidden` for a schema the
 * reader may not open (or the model does not hold), `external` for one in
 * another register, `schema` otherwise.
 *
 * @param {object} edge A model edge.
 * @param {object|null} shown The target schema, null when the reader may not see it.
 * @return {string} The state.
 */
function targetState(edge, shown) {
	if (edge.dangling === true) {
		return 'dangling'
	}

	if (shown === null) {
		return 'hidden'
	}

	return shown.external === true ? 'external' : 'schema'
}

/**
 * Apply Vue Flow position changes to the positions map.
 *
 * Every position frame moves the box (the canvas never does), and the map is
 * worth saving only when a drag ended: `save` is true then.
 *
 * @spec openspec/specs/schema-diagram/spec.md#requirement-the-register-page-draws-the-model
 * @param {Object<string, {x: number, y: number}>} positions The current positions.
 * @param {Array<object>} changes Vue Flow's node changes.
 * @return {{positions: Object<string, {x: number, y: number}>, save: boolean}} The new map, and whether to persist it.
 */
export function applyPositionChanges(positions, changes) {
	const next = { ...positions }
	let save = false
	const moves = (Array.isArray(changes) ? changes : []).filter(
		(change) => change?.type === 'position',
	)
	for (const change of moves) {
		if (isPoint(change.position)) {
			next[change.id] = { x: change.position.x, y: change.position.y }
		}

		save = save || change.dragging === false
	}

	return { positions: next, save }
}

/**
 * Escape text for an SVG text node or attribute.
 *
 * @param {string|number|null|undefined} value The text.
 * @return {string} The escaped text.
 */
function xml(value) {
	return String(value ?? '')
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&apos;')
}

/**
 * The height of a box in the SVG download.
 *
 * @param {object} node A canvas node.
 * @return {number} The height.
 */
function boxHeight(node) {
	return SVG_LINE_HEIGHT * (2 + node.data.properties.length)
}

/**
 * The drawn model as a standalone SVG document.
 *
 * Built from the nodes and edges as they are placed, not by serialising the
 * page: Vue Flow draws its boxes as HTML, so the rendered canvas holds only the
 * lines. Colours are fixed (black on white) because a downloaded file has no
 * theme to read CSS variables from.
 *
 * @spec openspec/specs/schema-diagram/spec.md#requirement-the-register-page-draws-the-model
 * @param {{nodes: Array<object>, edges: Array<object>}} canvas Canvas nodes, with positions, and canvas edges.
 * @param {{hidden: string, dangling: string}} labels The names of a schema the reader cannot open and of a broken link.
 * @return {string} The SVG document.
 */
export function modelToSvg({ nodes, edges }, labels) {
	const placed = new Map(nodes.map((node) => [node.id, node]))
	const lines = edges.map((edge) => svgEdge(edge, placed))
	const boxes = nodes.map((node) => svgBox(node, labels))

	return svgDocument(svgFrame(nodes), lines.join('') + boxes.join(''))
}

/**
 * The line and label of one edge, or nothing when an end is not drawn.
 *
 * @param {object} edge A canvas edge.
 * @param {Map<string, object>} placed The canvas nodes by id.
 * @return {string} The SVG fragment.
 */
function svgEdge(edge, placed) {
	const from = placed.get(edge.source)
	const to = placed.get(edge.target)
	if (!from || !to) {
		return ''
	}

	return svgEdgeMarkup(edge, edgeEnds(from, to))
}

/**
 * Where an edge starts and ends: the right of its source, the left of its target.
 *
 * @spec exclude SVG export geometry helper.
 * @param {object} from The source canvas node.
 * @param {object} to The target canvas node.
 * @return {{x1: number, y1: number, x2: number, y2: number}} The end points.
 */
function edgeEnds(from, to) {
	return {
		x1: from.position.x + SVG_NODE_WIDTH,
		y1: from.position.y + SVG_LINE_HEIGHT,
		x2: to.position.x,
		y2: to.position.y + SVG_LINE_HEIGHT,
	}
}

/**
 * The line and its label between two end points.
 *
 * @spec exclude SVG export markup helper.
 * @param {object} edge A canvas edge.
 * @param {{x1: number, y1: number, x2: number, y2: number}} ends The end points.
 * @return {string} The SVG fragment.
 */
function svgEdgeMarkup(edge, ends) {
	const { x1, y1, x2, y2 } = ends
	const dash = edge.data.dangling ? ' stroke-dasharray="4 4"' : ''
	return (
		`<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="#555"${dash}/>`
		+ `<text x="${(x1 + x2) / 2}" y="${(y1 + y2) / 2 - 4}" font-size="11" text-anchor="middle">${xml(edge.data.property)} (${xml(edge.data.marker)})</text>`
	)
}

/**
 * The title a box shows: a broken link's target, the hidden label, or the
 * schema's title (its slug without one).
 *
 * @param {object} node A canvas node.
 * @param {{hidden: string, dangling: string}} labels The hidden and dangling names.
 * @return {string} The title.
 */
function boxTitle(node, labels) {
	if (node.data.kind === 'dangling') {
		return `${labels.dangling}: ${node.data.target ?? ''}`
	}

	return node.data.readable === false
		? labels.hidden
		: (node.data.title ?? node.data.slug)
}

/**
 * One box: its frame, its title and a line per property.
 *
 * @param {object} node A canvas node.
 * @param {{hidden: string, dangling: string}} labels The hidden and dangling names.
 * @return {string} The SVG fragment.
 */
function svgBox(node, labels) {
	const { x, y } = node.position
	const dash =
		node.data.external || node.data.kind === 'dangling'
			? ' stroke-dasharray="4 4"'
			: ''
	const properties = node.data.properties.map((property, index) => {
		const type = property.type ? `: ${property.type}` : ''
		return `<text x="8" y="${SVG_LINE_HEIGHT * (index + 2)}" font-size="11">${xml(property.name)}${xml(type)}</text>`
	})

	return (
		`<g transform="translate(${x},${y})">`
		+ `<rect width="${SVG_NODE_WIDTH}" height="${boxHeight(node)}" rx="6" fill="#fff" stroke="#222"${dash}/>`
		+ `<text x="8" y="${SVG_LINE_HEIGHT}" font-size="13" font-weight="bold">${xml(boxTitle(node, labels))}</text>`
		+ properties.join('')
		+ '</g>'
	)
}

/**
 * The area every box fits in, the origin included, with a 10 pixel margin.
 *
 * @param {Array<object>} nodes Canvas nodes, with positions.
 * @return {{x: number, y: number, width: number, height: number}} The frame.
 */
function svgFrame(nodes) {
	const minX = Math.min(0, ...nodes.map((node) => node.position.x))
	const minY = Math.min(0, ...nodes.map((node) => node.position.y))
	const rights = nodes.map((node) => node.position.x + SVG_NODE_WIDTH)
	const bottoms = nodes.map((node) => node.position.y + boxHeight(node))
	const maxX = Math.max(0, ...rights)
	const maxY = Math.max(0, ...bottoms)

	return {
		x: minX - 10,
		y: minY - 10,
		width: maxX - minX + 20,
		height: maxY - minY + 20,
	}
}

/**
 * The SVG document around the drawn parts, on a white background.
 *
 * @param {{x: number, y: number, width: number, height: number}} frame The frame.
 * @param {string} body The drawn parts.
 * @return {string} The SVG document.
 */
function svgDocument(frame, body) {
	return (
		`<svg xmlns="http://www.w3.org/2000/svg" viewBox="${frame.x} ${frame.y} ${frame.width} ${frame.height}" width="${frame.width}" height="${frame.height}" font-family="sans-serif">`
		+ `<rect x="${frame.x}" y="${frame.y}" width="${frame.width}" height="${frame.height}" fill="#fff"/>`
		+ body
		+ '</svg>'
	)
}
