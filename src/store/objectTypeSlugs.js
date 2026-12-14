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

// The slug field each side of a register/schema pair is registered under.
const SLUG_KEYS = { register: 'registerSlug', schema: 'schemaSlug' }

/**
 * The slugs of a register/schema pair that the given register and schema
 * items carry, when they are that pair.
 *
 * @param {{register?: object|null, schema?: object|null}} items The register the register store holds and the schema the schema store holds.
 * @param {{register: string|number, schema: string|number}} pair The register and schema ids of the pair.
 * @return {{registerSlug?: string, schemaSlug?: string}} The slugs known.
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 */
export function slugsOfPair(items, pair) {
	const slugs = {}
	for (const [side, key] of Object.entries(SLUG_KEYS)) {
		const item = items?.[side]
		if (item?.slug && String(item.id) === String(pair[side])) {
			slugs[key] = item.slug
		}
	}
	return slugs
}

/**
 * The known slugs a registered type lacks.
 *
 * @param {object} config The type's registry entry.
 * @param {{registerSlug?: string, schemaSlug?: string}} known The slugs the stores know.
 * @return {{registerSlug?: string, schemaSlug?: string}} The slugs to add.
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 */
function missingSlugs(config, known) {
	const missing = {}
	for (const key of Object.values(SLUG_KEYS)) {
		if (!config[key] && known[key]) {
			missing[key] = known[key]
		}
	}
	return missing
}

/**
 * Register a register/schema object type with the slugs the stores know, or,
 * when the type is registered already without them, add the slugs known now.
 * Slugs a type already has are kept.
 *
 * @param {object} objectStore The package object store.
 * @param {{type: string, register: string|number, schema: string|number, slugs: object}} wanted The type key, its register and schema ids, and the slugs the stores know (slugsOfPair).
 * @return {void}
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 */
export function ensureTypeWithSlugs(objectStore, wanted) {
	const { type, register, schema, slugs } = wanted
	const config = objectStore.objectTypeRegistry?.[type]
	if (!config) {
		if (!objectStore.objectTypes?.includes(type)) {
			objectStore.registerObjectType(type, schema, register, slugs)
		}
		return
	}

	const missing = missingSlugs(config, slugs)
	if (Object.keys(missing).length > 0) {
		objectStore.objectTypeRegistry[type] = { ...config, ...missing }
	}
}
