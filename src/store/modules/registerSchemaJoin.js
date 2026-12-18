/**
 * The register list joined with the schema list, as the expanded read sent it.
 *
 * OpenRegister's pages read the registers and the schemas in the same boot wave. The
 * register read used to expand every schema into every register (`_extend[]=schemas`),
 * so the same schemas went over the wire twice (2.1 MB on a fleet install). The boot read
 * now keeps schema ids and carries each schema's object total in `schemaStats`
 * (`_extend[]=@self.schemaStats`); this puts the schema objects back in place.
 *
 * @spec openspec/specs/register-service-extensions/spec.md#requirement-the-registers-boot-read-carries-schema-ids-with-their-object-totals
 */

/**
 * The schema list by every identifier a register may name a schema with.
 *
 * @param {Array<object>} schemas The schema list.
 * @return {Map<string, object>} The schemas by id, uuid and slug.
 */
function schemasByIdentifier(schemas) {
	const byIdentifier = new Map()
	for (const schema of schemas) {
		for (const key of [schema?.uuid, schema?.slug, schema?.id].filter(
			isIdentifier,
		)) {
			byIdentifier.set(String(key), schema)
		}
	}
	return byIdentifier
}

/**
 * Whether a value can name a schema: anything but undefined, null and the empty string.
 *
 * @param {string|number|null|undefined} key The candidate identifier.
 * @return {boolean} True when it names a schema.
 */
function isIdentifier(key) {
	return key !== undefined && key !== null && key !== ''
}

/**
 * One schema as the expanded register read carried it: the list item without its
 * `@self` block, with `stats.objects.total` from the register's `schemaStats`.
 *
 * @param {object} schema The schema list item.
 * @param {object} schemaStats The register's totals by schema id.
 * @return {object} The expanded schema.
 */
function expandedSchema(schema, schemaStats) {
	const expanded = { ...schema }
	delete expanded['@self']
	const total = Number(schemaStats?.[String(schema.id)]?.objects?.total ?? 0)
	expanded.stats = { objects: { total: Number.isFinite(total) ? total : 0 } }
	return expanded
}

/**
 * The registers with their schema ids replaced by the schemas of the list.
 *
 * Returns null when a register names a schema the list does not hold (one the reader's
 * schema list does not show, or an orphan id): the caller then reads the expanded list,
 * which keeps such entries exactly as before.
 *
 * @param {Array<object>} registers The registers, schemas as ids, each with `schemaStats`.
 * @param {Array<object>} schemas The schema list.
 * @return {Array<object>|null} The registers as the expanded read sent them, or null.
 * @spec openspec/specs/register-service-extensions/spec.md#requirement-the-registers-boot-read-carries-schema-ids-with-their-object-totals
 */
export function joinRegisterSchemas(registers, schemas) {
	if (!Array.isArray(registers) || !Array.isArray(schemas)) {
		return null
	}
	const byIdentifier = schemasByIdentifier(schemas)
	const joined = []
	for (const register of registers) {
		const expanded = expandedSchemasOf(register, byIdentifier)
		if (expanded === null) {
			return null
		}
		joined.push(withSchemas(register, expanded))
	}
	return joined
}

/**
 * One register's schema ids as the expanded schemas, or null when the list lacks one.
 *
 * @param {object} register The register, schemas as ids, with `schemaStats`.
 * @param {Map<string, object>} byIdentifier The schemas by id, uuid and slug.
 * @return {Array<object>|null} The expanded schemas, or null.
 */
function expandedSchemasOf(register, byIdentifier) {
	const expanded = []
	for (const schemaId of register?.schemas ?? []) {
		const schema = byIdentifier.get(String(schemaId))
		if (schema === undefined) {
			return null
		}
		expanded.push(expandedSchema(schema, register.schemaStats))
	}
	return expanded
}

/**
 * A register with its schemas replaced and its `schemaStats` left off.
 *
 * @param {object} register The register as the boot read sent it.
 * @param {Array<object>} schemas The expanded schemas.
 * @return {object} The register as the expanded read sent it.
 */
function withSchemas(register, schemas) {
	const plain = { ...register, schemas }
	delete plain.schemaStats
	return plain
}
