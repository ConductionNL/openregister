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
		for (const key of [schema?.uuid, schema?.slug, schema?.id]) {
			if (key !== undefined && key !== null && key !== '') {
				byIdentifier.set(String(key), schema)
			}
		}
	}
	return byIdentifier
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
		const expanded = []
		for (const schemaId of register?.schemas ?? []) {
			const schema = byIdentifier.get(String(schemaId))
			if (schema === undefined) {
				return null
			}
			expanded.push(expandedSchema(schema, register.schemaStats))
		}
		const plain = { ...register, schemas: expanded }
		delete plain.schemaStats
		joined.push(plain)
	}
	return joined
}

/**
 * Whether schema list rows are the summary form (`?_view=summary`): the server leaves
 * `properties` out of every summary row and puts it on every full one.
 *
 * @param {Array<object>} schemas The schema list rows as the server sent them.
 * @return {boolean} True when a row has no `properties`.
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-schema-list-can-be-read-as-a-summary-without-property-definitions
 */
export function isSummaryRows(schemas) {
	return Array.isArray(schemas) && schemas.some((schema) => schema && typeof schema === 'object' && !('properties' in schema))
}

/**
 * The registers with each joined schema replaced by the full schema of the same id, its
 * object total kept; a register without such a schema comes back as it was.
 *
 * @param {Array<object>} registers The registers, schemas joined from the summary list.
 * @param {Array<object>} schemas The full schema list rows.
 * @return {Array<object>} The registers.
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-schema-list-can-be-read-as-a-summary-without-property-definitions
 */
export function withFullSchemas(registers, schemas) {
	if (!Array.isArray(registers) || !Array.isArray(schemas) || schemas.length === 0) {
		return registers
	}
	const byId = new Map(schemas.filter((schema) => schema?.id !== undefined).map((schema) => [String(schema.id), schema]))
	return registers.map((register) => {
		if (!Array.isArray(register?.schemas)) {
			return register
		}
		let swapped = false
		const joined = register.schemas.map((entry) => {
			const full = entry && typeof entry === 'object' ? byId.get(String(entry.id)) : undefined
			if (full === undefined) {
				return entry
			}
			swapped = true
			const expanded = { ...full }
			delete expanded['@self']
			if (entry.stats !== undefined) {
				expanded.stats = entry.stats
			}
			return expanded
		})
		return swapped ? { ...register, schemas: joined } : register
	})
}
