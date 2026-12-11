/**
 * The register and schema slugs an object type is registered with in the
 * package object store (nextcloud-vue's `registerObjectType` fourth
 * argument). A live collection subscription to a type registered without
 * them makes the package read the register and schema again just to learn
 * the slugs; these helpers hand over the slugs the register and schema stores
 * already hold, whichever view registers the type first.
 *
 * No store is created here, so views and composables can import it without
 * pulling in the object store module.
 *
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * The slugs of a register/schema pair that the given register and schema
 * items carry, when they are that pair.
 *
 * @param {object|null} registerItem The register the register store holds.
 * @param {object|null} schemaItem The schema the schema store holds.
 * @param {string|number} registerId The register id of the pair.
 * @param {string|number} schemaId The schema id of the pair.
 * @return {{registerSlug?: string, schemaSlug?: string}} The slugs known.
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 */
export function slugsOfPair(registerItem, schemaItem, registerId, schemaId) {
	const slugs = {}
	if (registerItem?.slug && String(registerItem.id) === String(registerId)) {
		slugs.registerSlug = registerItem.slug
	}
	if (schemaItem?.slug && String(schemaItem.id) === String(schemaId)) {
		slugs.schemaSlug = schemaItem.slug
	}
	return slugs
}

/**
 * Register a register/schema object type with the slugs the stores know, or,
 * when the type is registered already without them, add the slugs known now.
 * Slugs a type already has are kept.
 *
 * @param {object} objectStore The package object store.
 * @param {string} type The type key.
 * @param {string|number} schemaId The schema id.
 * @param {string|number} registerId The register id.
 * @param {{registerSlug?: string, schemaSlug?: string}} known The slugs the stores know (slugsOfPair).
 * @return {void}
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 */
export function ensureTypeWithSlugs(objectStore, type, schemaId, registerId, known) {
	const config = objectStore.objectTypeRegistry?.[type]
	if (!config) {
		if (!objectStore.objectTypes?.includes(type)) {
			objectStore.registerObjectType(type, schemaId, registerId, known)
		}
		return
	}

	const missing = {}
	if (!config.registerSlug && known.registerSlug) {
		missing.registerSlug = known.registerSlug
	}
	if (!config.schemaSlug && known.schemaSlug) {
		missing.schemaSlug = known.schemaSlug
	}
	if (Object.keys(missing).length > 0) {
		objectStore.objectTypeRegistry[type] = { ...config, ...missing }
	}
}
