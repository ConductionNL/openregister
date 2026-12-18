/**
 * Switching the open view's presentation on the Tables page (REQ-VIEW-PRES-07).
 *
 * A user who may edit the view saves the switch on the view. A user who may
 * only read it changes the current page alone, and is offered to save the
 * result as a new view of their own.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/** Whether each `@self.access` level the server answers may edit the view. */
const EDIT_BY_ACCESS = Object.freeze({ owner: true, write: true, read: false })

/**
 * Whether the current user may edit the view. The server answers this as
 * `@self.access` (owner, write or read); an older answer without it falls
 * back to ownership.
 *
 * @param {object|null} view The open view
 * @param {string|null} uid The current user's id
 * @return {boolean}
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-tables-page-switches-the-open-views-presentation-req-view-pres-07
 */
export function mayEditView(view, uid) {
	if (!view) {
		return false
	}
	const access = view['@self']?.access
	if (Object.hasOwn(EDIT_BY_ACCESS, access)) {
		return EDIT_BY_ACCESS[access]
	}
	return !!uid && view.owner === uid
}

/**
 * Apply a switch. An editor's switch is saved through `updateView`; a
 * reader's switch is returned as a session presentation and nothing is
 * stored.
 *
 * @param {object} args The switch
 * @param {object} args.view The open view
 * @param {object} args.presentation The chosen presentation
 * @param {string|null} args.uid The current user's id
 * @param {Function} args.updateView The store's `updateView(id, data)`
 * @return {Promise<{saved: boolean, session: object|null}>}
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-tables-page-switches-the-open-views-presentation-req-view-pres-07
 */
export async function switchPresentation({ view, presentation, uid, updateView }) {
	if (mayEditView(view, uid) === false) {
		return { saved: false, session: presentation }
	}
	await updateView(view.id || view.uuid, { ...view, presentation })
	return { saved: true, session: null }
}

/**
 * The payload for "Save as new view": the open view's search with the
 * presentation the reader chose, private to them.
 *
 * @param {object} view The open view
 * @param {object} choice What the reader chose
 * @param {object} choice.presentation The session presentation
 * @param {string} choice.name The new view's name
 * @return {object}
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-tables-page-switches-the-open-views-presentation-req-view-pres-07
 */
export function newViewFrom(view, { presentation, name }) {
	return {
		name: name.trim(),
		description: view.description || '',
		isPublic: false,
		isDefault: false,
		configuration: view.configuration || {},
		presentation,
	}
}
