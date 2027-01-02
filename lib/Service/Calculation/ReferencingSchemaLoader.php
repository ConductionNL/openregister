<?php

/**
 * OpenRegister Referencing Schema Loader
 *
 * Loads the schemas of a register that declare `x-openregister-references`,
 * the only ones whose materialised calculations can read another schema's
 * fields, for ReferencedCalculationRefresher.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use Throwable;

/**
 * The schemas of a register that declare references, in register order.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
 */
final class ReferencingSchemaLoader {

	/**
	 * The configuration key a schema declares its references under.
	 */
	private const REFERENCES_KEY = 'x-openregister-references';

	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog The schemas: the declaring rows, the stored rows and find().
	 */
	public function __construct(
		private readonly RegisterSchemaCatalogInterface $catalog,
	) {
	}//end __construct()

	/**
	 * The schemas of a register that declare references, in register order.
	 *
	 * Only a schema whose configuration carries `x-openregister-references` can
	 * read another schema's fields (MaterialisedReferenceReads reads nothing else), so only
	 * those are loaded: one query narrowed to configurations that mention the
	 * key, instead of every schema of the register (dossiq: 187 schemas, ~12 ms
	 * of every update that changes a field, for the 4 that declare references).
	 * Composition does not change a schema's configuration, so a composed schema
	 * is found by its stored row and then loaded through find(), which merges
	 * inherited properties and skips a schema whose composition cannot be
	 * resolved, as before; so is any non-numeric identifier. When the narrowed
	 * read fails, every schema of the register is loaded as before.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<int, Schema> The schemas that could be loaded.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	public function schemasOf(Register $register): array {
		$ids = array_values((array)($register->getSchemas()));
		try {
			$declaring = $this->declaringSchemas();
		} catch (Throwable) {
			return $this->everyRegisterSchema(ids: $ids);
		}

		return $this->loadSchemas(ids: self::declaredOrUnresolved(ids: $ids, declaring: $declaring), rows: $declaring);
	}//end schemasOf()

	/**
	 * The schema identifiers that may declare references: a numeric id among the declaring rows, or any other identifier.
	 *
	 * @param array<int, int|string> $ids       The register's schema identifiers.
	 * @param array<int, Schema>     $declaring The schemas that declare references, by id.
	 *
	 * @return array<int, int|string> The identifiers, in register order.
	 */
	private static function declaredOrUnresolved(array $ids, array $declaring): array {
		$kept = [];
		foreach ($ids as $schemaId) {
			if (is_numeric($schemaId) === true && isset($declaring[(int)$schemaId]) === false) {
				continue;
			}

			$kept[] = $schemaId;
		}

		return $kept;
	}//end declaredOrUnresolved()

	/**
	 * Schemas in register order: a plain stored row as is, anything else through find(); one that cannot be loaded is left out.
	 *
	 * @param array<int, int|string> $ids  The schema identifiers.
	 * @param array<int, Schema>     $rows The stored rows at hand, by id.
	 *
	 * @return array<int, Schema> The schemas that could be loaded.
	 */
	private function loadSchemas(array $ids, array $rows): array {
		$schemas = [];
		foreach ($ids as $schemaId) {
			$schema = $this->rowOrFound(schemaId: $schemaId, rows: $rows);
			if ($schema !== null) {
				$schemas[] = $schema;
			}
		}

		return $schemas;
	}//end loadSchemas()

	/**
	 * A schema from its stored row when that row is plain, else through find().
	 *
	 * @param int|string         $schemaId The identifier.
	 * @param array<int, Schema> $rows     The stored rows at hand, by id.
	 *
	 * @return Schema|null The schema, or null when it cannot be loaded.
	 */
	private function rowOrFound(int|string $schemaId, array $rows): ?Schema {
		$row = null;
		if (is_numeric($schemaId) === true) {
			$row = ($rows[(int)$schemaId] ?? null);
		}

		if ($row !== null && self::isComposed(schema: $row) === false) {
			return $row;
		}

		return $this->foundOrNull(schemaId: $schemaId);
	}//end rowOrFound()

	/**
	 * Every schema of the instance that declares references, by id (stored rows).
	 *
	 * @return array<int, Schema>
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	private function declaringSchemas(): array {
		$declaring = [];
		foreach ($this->catalog->schemas()->findAllWithConfigurationKey(key: self::REFERENCES_KEY, _multitenancy: false) as $schema) {
			$declaring[(int)$schema->getId()] = $schema;
		}

		return $declaring;
	}//end declaringSchemas()

	/**
	 * Every schema of a register, in register order: plain schemas with numeric ids from one query.
	 *
	 * @param array<int, int|string> $ids The register's schema identifiers.
	 *
	 * @return array<int, Schema> The schemas that could be loaded.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	private function everyRegisterSchema(array $ids): array {
		return $this->loadSchemas(ids: $ids, rows: $this->storedRows(ids: $ids));
	}//end everyRegisterSchema()

	/**
	 * The stored rows of the numeric schema ids, by id, from one query; none when that query fails.
	 *
	 * @param array<int, int|string> $ids The schema identifiers.
	 *
	 * @return array<int, Schema> The rows.
	 */
	private function storedRows(array $ids): array {
		$numeric = array_values(array_filter($ids, static fn ($id): bool => is_numeric($id) === true));
		$bulk    = [];
		try {
			foreach ($this->catalog->schemas()->findMultipleOptimized(ids: array_map('intval', $numeric)) as $key => $row) {
				$bulk[(int)($row->getId() ?? $key)] = $row;
			}
		} catch (Throwable) {
			return [];
		}

		return $bulk;
	}//end storedRows()

	/**
	 * A schema through find() (composition resolved), or null when it cannot be loaded.
	 *
	 * @param int|string $schemaId The identifier.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	private function foundOrNull(int|string $schemaId): ?Schema {
		try {
			return $this->catalog->schemas()->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable) {
			return null;
		}
	}//end foundOrNull()

	/**
	 * Whether a schema composes others, so its stored row is not the schema find() returns.
	 *
	 * @param Schema $schema The unresolved schema row.
	 *
	 * @return bool
	 */
	private static function isComposed(Schema $schema): bool {
		return empty($schema->getAllOf()) === false
			|| empty($schema->getOneOf()) === false
			|| empty($schema->getAnyOf()) === false;
	}//end isComposed()
}//end class
