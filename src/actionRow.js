/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

/**
 * The record a manifest action handler acts on. nextcloud-vue calls a named
 * handler as `fn({ actionId, item })`, so the row is `item`; a direct call
 * with the row itself passes it through.
 *
 * @param {object} [arg] The dispatch scope, or the row
 * @return {object|undefined} The row, or undefined for a header action
 */
export function actionRow(arg) {
	if (arg && typeof arg === 'object' && 'actionId' in arg) {
		return arg.item
	}
	return arg
}

/**
 * Wrap handlers that take the row, so the names the manifest registers get the
 * row out of nextcloud-vue's dispatch scope.
 *
 * @param {Object<string, function(object): (void|Promise<unknown>)>} handlers Handlers by name
 * @return {Object<string, function(object): (void|Promise<unknown>)>} The wrapped handlers
 */
export function rowHandlers(handlers) {
	return Object.fromEntries(Object.entries(handlers).map(([name, fn]) => [name, (arg) => fn(actionRow(arg))]))
}
