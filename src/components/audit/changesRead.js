/**
 * The first page of a schema's or register's changes, read once and handed
 * to whoever asks for it first.
 *
 * A page that shows an EntityChangesList only once another read has ended
 * (register detail mounts its footer after the register's dashboard read)
 * can start the changes read when it is created, from the route's id, so the
 * two reads go out together instead of one after the other. The list then
 * takes that read in flight instead of sending its own.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-reads-its-changes-beside-the-register
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** Rows per page of the changes endpoint. */
export const CHANGES_PAGE_SIZE = 20

/**
 * How long a read started ahead stays takeable. A page that never mounts its
 * list (the register was not found) must not hand a later visit an old answer.
 */
const KEEP_MS = 10000

/** @type {Map<string, {promise: Promise<object>, at: number}>} */
const ahead = new Map()

/**
 * The key of an entity's first changes page.
 *
 * @param {string} kind `schemas` or `registers`
 * @param {number|string} id The entity id
 * @return {string}
 */
function keyOf(kind, id) {
	return `${kind}/${String(id)}`
}

/**
 * Read one page of an entity's changes.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-reads-its-changes-beside-the-register
 * @param {string} kind `schemas` or `registers`
 * @param {number|string} id The entity id
 * @param {number} page The page, from 1
 * @return {Promise<object>} The axios response
 */
export function readChanges(kind, id, page) {
	const url = generateUrl('/apps/openregister/api/v1/{kind}/{id}/changes', { kind, id })
	return axios.get(url, { params: { _page: page, _limit: CHANGES_PAGE_SIZE } })
}

/**
 * Start reading an entity's first changes page now, for a list that mounts later.
 * A read already started for the same entity is kept.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-reads-its-changes-beside-the-register
 * @param {string} kind `schemas` or `registers`
 * @param {number|string} id The entity id
 * @return {void}
 */
export function readChangesAhead(kind, id) {
	const key = keyOf(kind, id)
	const held = ahead.get(key)
	if (held && Date.now() - held.at < KEEP_MS) {
		return
	}
	const promise = readChanges(kind, id, 1)
	// A read nobody takes must not surface as an unhandled rejection; the
	// list that takes it still sees the failure.
	promise.catch(() => {})
	ahead.set(key, { promise, at: Date.now() })
}

/**
 * The first changes page started ahead for this entity, once: a later call
 * (a reload, another visit) reads afresh. Null when none was started, or it
 * was started too long ago.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-reads-its-changes-beside-the-register
 * @param {string} kind `schemas` or `registers`
 * @param {number|string} id The entity id
 * @return {Promise<object>|null}
 */
export function takeChangesAhead(kind, id) {
	const key = keyOf(kind, id)
	const held = ahead.get(key)
	ahead.delete(key)
	if (!held || Date.now() - held.at >= KEEP_MS) {
		return null
	}
	return held.promise
}
