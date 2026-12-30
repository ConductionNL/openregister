<?php

/**
 * One pass of CacheHandler over the magic tables for the names of a set of UUIDs.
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
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Register;

/**
 * The UUIDs asked, the schemas of the registers walked, and the names found so far.
 *
 * Built by CacheHandler::batchLoadNamesFromMagicTables() and never handed out of it (ADR-011 Rule 3).
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */
final class MagicNameLoadRun {

	/**
	 * The schemas of every register walked, keyed by id.
	 *
	 * @var array
	 */
	public array $schemaMap = [];

	/**
	 * Map of UUID to name, owning organisation and name source found so far.
	 *
	 * @var array<string, array{name: string, organisation: string|null, source: string|null}>
	 */
	public array $results = [];

	/**
	 * Constructor for MagicNameLoadRun.
	 *
	 * @param array $uuidList The UUID-like identifiers to look up.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly array $uuidList,
	) {
	}//end __construct()

	/**
	 * The UUIDs asked that have no name yet, in the order they were asked.
	 *
	 * @return string[] The UUIDs still open.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function remainingUuids(): array {
		return array_values(array_diff($this->uuidList, array_keys($this->results)));
	}//end remainingUuids()

	/**
	 * The name query on one schema's magic table in a register, for the UUIDs still open.
	 *
	 * @param Register   $register The register.
	 * @param int|string $schemaId The schema id, as the register lists it.
	 *
	 * @return NameTableQuery The query.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function tableQuery(Register $register, int|string $schemaId): NameTableQuery {
		$table = new MagicNameTable(registerId: $register->getId(), schemaId: $schemaId);
		return new NameTableQuery(
			tableName: $table->tableName(),
			uuids: $this->remainingUuids(),
			source: CacheHandler::objectNameSource(register: $table->registerId, schema: $table->schemaId)
		);
	}//end tableQuery()
}//end class
