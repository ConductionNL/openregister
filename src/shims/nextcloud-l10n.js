/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @nextcloud/l10n, with translate() (and t()) remembering its plain answers.
 *
 * The build resolves every `@nextcloud/l10n` import (OpenRegister's own,
 * nextcloud-vue's) to this module; everything else is the package as it is.
 *
 * Why: @nextcloud/l10n 3.x runs DOMPurify.sanitize over every answer, and
 * DOMPurify parses its whole configuration again on each call before it
 * notices a plain label holds no markup. A page asks the same labels hundreds
 * of times while it mounts (9-12 ms of main thread per OpenRegister page load
 * went into DOMPurify). A call without placeholders, number or options always
 * answers the same for the same catalogue, so it is answered once per
 * catalogue and remembered.
 *
 * Nothing goes stale: registering translations gives the app a NEW catalogue
 * object (registerAppTranslations spreads the old and the new entries into a
 * fresh one), and answers are remembered per catalogue object. An app without
 * a registered catalogue, and every call with placeholders, a number or
 * options, goes to the package each time.
 *
 * @spec exclude Build shim over a third-party package; no product behaviour.
 */
import { translate as translateEach } from '@nextcloud/l10n-actual'

export * from '@nextcloud/l10n-actual'

/**
 * The most answers remembered per catalogue: a caller that translates data
 * (any string it is handed) must not grow the memory without bound.
 *
 * @type {number}
 */
export const MAX_REMEMBERED = 10000

/**
 * Remembered answers per catalogue object: catalogue -> (text -> answer).
 *
 * @type {WeakMap<object, Map<string, string>>}
 */
const answered = new WeakMap()

/**
 * Translate a string, as @nextcloud/l10n does; a plain call is answered once per catalogue.
 *
 * @param {string} app The app id.
 * @param {string} text The string to translate.
 * @param {object|number} [vars] Placeholders, or the number.
 * @param {number|object} [number] The number, or the options.
 * @param {object} [options] The options.
 * @return {string} The translation.
 */
export function translate(app, text, vars, number, options) {
	if (vars !== undefined || number !== undefined || options !== undefined || typeof text !== 'string') {
		return translateEach(app, text, vars, number, options)
	}

	const catalogue = globalThis._oc_l10n_registry_translations?.[app]
	if (catalogue === undefined || catalogue === null || typeof catalogue !== 'object') {
		return translateEach(app, text)
	}

	let known = answered.get(catalogue)
	if (known === undefined) {
		known = new Map()
		answered.set(catalogue, known)
	}

	let answer = known.get(text)
	if (answer === undefined) {
		answer = translateEach(app, text)
		if (known.size < MAX_REMEMBERED) {
			known.set(text, answer)
		}
	}

	return answer
}

export { translate as t }
