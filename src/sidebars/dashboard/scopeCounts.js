/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The register and schema counts the dashboard sidebar shows when it has read
 * only the totals: counted from the register and schema lists, in the scope
 * the totals were read for.
 *
 * @spec exclude Client-side counting for the dashboard sidebar's totals table.
 */

/**
 * How many schemas are in scope: the selected schema, else the selected
 * register's schemas, else every schema in the list.
 *
 * @param {object|null} register The selected register, if any.
 * @param {object} schemas The schema store (`schemaItem`, `schemaList`).
 * @return {number} The schema count.
 */
function scopedSchemaCount(register, schemas) {
	if (schemas.schemaItem) {
		return 1
	}
	if (register) {
		return register.schemas?.length || 0
	}
	return schemas.schemaList?.length || 0
}

/**
 * The register and schema counts in the scope of the selected register and
 * schema.
 *
 * @param {object} registers The register store (`registerItem`, `registerList`).
 * @param {object} schemas The schema store (`schemaItem`, `schemaList`).
 * @return {{registers: number, schemas: number}} The counts.
 */
export function scopeCounts(registers, schemas) {
	const register = registers.registerItem
	return {
		registers: register ? 1 : (registers.registerList?.length || 0),
		schemas: scopedSchemaCount(register, schemas),
	}
}
