<?php

/**
 * One schema's magic table in a register, as the name warm-up reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

namespace OCA\OpenRegister\Service\Object;

/**
 * The register id and the schema id, as the register lists it, that name one magic table.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class MagicNameTable {

	/**
	 * Constructor.
	 *
	 * @param int|string|null $registerId The register's id; null for a register that was never saved.
	 * @param int|string      $schemaId   The schema id, as the register lists it.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public readonly int|string|null $registerId,
		public readonly int|string $schemaId,
	) {
	}//end __construct()

	/**
	 * The table's name, with the database prefix placeholder.
	 *
	 * @return string The table name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function tableName(): string {
		return '*PREFIX*openregister_table_' . $this->registerId . '_' . $this->schemaId;
	}//end tableName()
}//end class
