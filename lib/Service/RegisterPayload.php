<?php

/**
 * OpenRegister RegisterPayload
 *
 * Turns registers into their API payload, with `_extend` applied and, when
 * asked for, the per-schema object counts under `@self.stats`.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Serializer\RegisterExpansion;
use OCA\OpenRegister\Service\Serializer\RegisterListExtension;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The serialized form of one register or a page of registers.
 *
 * @spec openspec/specs/register-service-extensions/spec.md
 */
final class RegisterPayload {
	/**
	 * Counts each schema's objects in its magic table.
	 *
	 * @var RegisterSchemaObjectCounter
	 */
	private readonly RegisterSchemaObjectCounter $counter;

	/**
	 * Constructor.
	 *
	 * @param RegisterSerializer          $serializer   Applies `_extend` to registers.
	 * @param SchemaMapperInterface       $schemaMapper Resolves a register's schema ids for the stats.
	 * @param IDBConnection               $db           The connection the object counts are read through.
	 * @param LoggerInterface             $logger       Logs a failed count.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterSerializer $serializer,
		private readonly SchemaMapperInterface $schemaMapper,
		IDBConnection $db,
		LoggerInterface $logger,
	) {
		$this->counter = new RegisterSchemaObjectCounter(db: $db, logger: $logger);
	}//end __construct()

	/**
	 * Serialize one register with `_extend` applied.
	 *
	 * @param Register      $register The register.
	 * @param array<string> $_extend  The requested extensions.
	 *
	 * @return array<string, mixed> The register's payload.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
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
	 * Serialize a page of registers with `_extend` applied.
	 *
	 * @param Register[]    $registers The registers.
	 * @param array<string> $_extend   The requested extensions.
	 *
	 * @return array<int, array<string, mixed>> The registers' payloads.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function page(array $registers, array $_extend): array {
		return $this->serializer->serializePage(
			registers: $registers,
			extension: new RegisterListExtension(
				extend: $_extend,
				statsByRegister: $this->statsByRegisterId(registers: $registers, _extend: $_extend)
			)
		);
	}//end page()

	/**
	 * Count each schema's objects in a register.
	 *
	 * @param int   $registerId The register's id.
	 * @param array $schemas    The schemas to count.
	 *
	 * @return array The counts per schema id; empty for no schemas.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function counts(int $registerId, array $schemas): array {
		if (empty($schemas) === true) {
			return [];
		}

		return $this->counter->counts(registerId: $registerId, schemas: $schemas);
	}//end counts()

	/**
	 * Whether the extensions ask for the schemas with their stats.
	 *
	 * @param array<string> $_extend The requested extensions.
	 *
	 * @return bool True when both `schemas` and `@self.stats` are asked for.
	 */
	private function wantsSchemaStats(array $_extend): bool {
		return in_array('schemas', $_extend, true) === true
			&& in_array('@self.stats', $_extend, true) === true;
	}//end wantsSchemaStats()

	/**
	 * The object counts of one register's schemas.
	 *
	 * @param Register $register The register.
	 *
	 * @return array The counts per schema id.
	 */
	private function statsFor(Register $register): array {
		return $this->counts(
			registerId: (int) $register->getId(),
			schemas: $this->resolveSchemasForStats(schemaIds: $register->getSchemas())
		);
	}//end statsFor()

	/**
	 * The stats of each register, keyed by register id, or null when not asked for.
	 *
	 * @param Register[]    $registers The registers.
	 * @param array<string> $_extend   The requested extensions.
	 *
	 * @return array<int, array>|null The stats per register id.
	 */
	private function statsByRegisterId(array $registers, array $_extend): ?array {
		if ($this->wantsSchemaStats(_extend: $_extend) === false) {
			return null;
		}

		$statsByRegisterId = [];
		foreach ($registers as $register) {
			$statsByRegisterId[(int) $register->getId()] = $this->statsFor(register: $register);
		}

		return $statsByRegisterId;
	}//end statsByRegisterId()

	/**
	 * The schemas behind a register's schema ids; ids without a schema are skipped.
	 *
	 * @param array $schemaIds The register's schema ids.
	 *
	 * @return array The schemas found.
	 */
	private function resolveSchemasForStats(array $schemaIds): array {
		$schemas = [];
		foreach ($schemaIds as $schemaId) {
			try {
				// Stays global: the id IS the register's own entry for the schema, so there is no id set to narrow a
				// legacy slug entry against.
				$schemas[] = $this->schemaMapper->find(id: $schemaId, _multitenancy: false);
			} catch (DoesNotExistException $e) {
				// Orphan IDs cannot contribute to stats; the RegisterSerializer logs the orphan during expansion.
				continue;
			}
		}

		return $schemas;
	}//end resolveSchemasForStats()
}//end class
