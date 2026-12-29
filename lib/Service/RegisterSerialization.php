<?php

/**
 * OpenRegister Register Serialization
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\Serializer\RegisterExpansion;
use OCA\OpenRegister\Service\Serializer\RegisterListExtension;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * How {@see RegisterService} turns registers into payloads: `_extend` applied, with each schema's object
 * counts when both `schemas` and `@self.stats` are asked.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class RegisterSerialization {

	/**
	 * Counts each schema's objects in its magic table for a register's stats.
	 *
	 * @var RegisterSchemaObjectCounter
	 */
	private readonly RegisterSchemaObjectCounter $schemaObjectCounter;

	/**
	 * Constructor
	 *
	 * @param RegisterServiceStorage $storage    Register and schema mappers and the raw connection.
	 * @param RegisterSerializer     $serializer Applies `_extend` post-processing.
	 * @param LoggerInterface        $logger     Logger for failed counts.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterServiceStorage $storage,
		private readonly RegisterSerializer $serializer,
		LoggerInterface $logger,
	) {
		$this->schemaObjectCounter = new RegisterSchemaObjectCounter(db: $storage->db, logger: $logger);
	}//end __construct()

	/**
	 * Serialize one register with `_extend` applied, with its per-schema counts when both `schemas` and `@self.stats` are asked.
	 *
	 * @param Register      $register The register.
	 * @param array<string> $_extend  Extension keys to apply.
	 *
	 * @return array Serialized register payload.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegisterExpansion is a stateless helper over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function one(Register $register, array $_extend): array {
		$stats = null;
		if ($this->wantsSchemaStats(_extend: $_extend) === true) {
			$stats = $this->statsFor(register: $register);
		}

		return $this->serializer->serializeExpanded(
			$register,
			RegisterExpansion::fromExtend(extend: $_extend, schemaStats: $stats)
		);
	}//end one()

	/**
	 * Whether `_extend` asks for both `schemas` and `@self.stats`, the case that needs per-schema counts.
	 *
	 * @param array<string> $_extend Extension keys.
	 *
	 * @return bool True when both are requested.
	 */
	private function wantsSchemaStats(array $_extend): bool {
		return in_array('schemas', $_extend, true) === true
			&& in_array('@self.stats', $_extend, true) === true;
	}//end wantsSchemaStats()

	/**
	 * The per-schema object counts of one register.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<int, array{total: int}> Schema id to counts.
	 */
	private function statsFor(Register $register): array {
		return $this->counts(
			registerId: (int)$register->getId(),
			schemas: $this->resolveSchemasForStats(schemaIds: $register->getSchemas())
		);
	}//end statsFor()

	/**
	 * Per-register schema counts when `_extend` asks for them, else null.
	 *
	 * @param Register[]    $registers The registers to count for.
	 * @param array<string> $_extend   Extension keys.
	 *
	 * @return array<int, array<int, array{total: int}>>|null Register id to schema counts.
	 */
	private function statsByRegisterId(array $registers, array $_extend): ?array {
		if ($this->wantsSchemaStats(_extend: $_extend) === false) {
			return null;
		}

		$statsByRegisterId = [];
		foreach ($registers as $register) {
			$statsByRegisterId[(int)$register->getId()] = $this->statsFor(register: $register);
		}

		return $statsByRegisterId;
	}//end statsByRegisterId()

	/**
	 * Resolve schema IDs to hydrated objects for stats computation.
	 *
	 * `getSchemaObjectCounts()` reads `tablePrefix` and `slug` off each
	 * schema (used to build the magic-table name). The serializer hands
	 * us bare IDs, so we resolve them here. Orphan IDs are silently
	 * dropped — they cannot produce a stats lookup anyway.
	 *
	 * @param array $schemaIds Schema ID array (int|string).
	 *
	 * @return array<int,\OCA\OpenRegister\Db\Schema> Resolved schema entities for the stats query.
	 */
	private function resolveSchemasForStats(array $schemaIds): array {
		$schemas = [];
		foreach ($schemaIds as $schemaId) {
			try {
				// Stays global: the id IS the register's own entry for the schema, so there is no id set to narrow a
				// legacy slug entry against.
				$schemas[] = $this->storage->schemaMapper->find(id: $schemaId, _multitenancy: false);
			} catch (DoesNotExistException $e) {
				// Orphan IDs cannot contribute to stats; skip silently.
				// The RegisterSerializer logs the orphan when it hits the
				// same ID during expansion.
				continue;
			}
		}

		return $schemas;
	}//end resolveSchemasForStats()

	/**
	 * Serialize a page of registers with `_extend` applied.
	 *
	 * @param Register[]    $registers The registers of the page.
	 * @param array<string> $_extend   Extension keys to apply.
	 *
	 * @return array Serialized register payloads.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function page(array $registers, array $_extend): array {
		return $this->serializer->serializePage(
			registers: $registers,
			extension: new RegisterListExtension(extend: $_extend, statsByRegister: $this->statsByRegisterId(registers: $registers, _extend: $_extend))
		);
	}//end page()

	/**
	 * Each schema's object counts in one register, empty for no schemas.
	 *
	 * @param int   $registerId The register.
	 * @param array $schemas    The schemas to count.
	 *
	 * @return array The counts per schema.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function counts(int $registerId, array $schemas): array {
		if (empty($schemas) === true) {
			return [];
		}

		return $this->schemaObjectCounter->counts(registerId: $registerId, schemas: $schemas);
	}//end counts()
}//end class
