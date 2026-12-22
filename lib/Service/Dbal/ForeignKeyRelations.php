<?php

/**
 * Foreign Key Relations
 *
 * Maps an external database's single-column foreign keys onto the relation
 * dialect of the introspected schemas, with their inverse sides.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dbal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dbal;

use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Types foreign-key columns as relations to the referenced schema and adds each inverse side.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class ForeignKeyRelations {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Secret-free diagnostics.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Map single-column foreign keys onto the relation dialect and add inverses.
	 *
	 * Each record carries its schema slug; the records' keys are the tables a
	 * key may target.
	 *
	 * @param AbstractSchemaManager               $schemaManager The schema manager.
	 * @param array<string, array<string, mixed>> $tables        The working records, keyed by table name (mutated).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function apply(AbstractSchemaManager $schemaManager, array &$tables): void {
		foreach ($tables as $tableName => $record) {
			if ($record['isView'] === true) {
				continue;
			}

			foreach ($this->foreignKeysFor(schemaManager: $schemaManager, tableName: $tableName) as $key) {
				$this->applyForeignKey(key: $key, tables: $tables);
			}
		}
	}//end apply()

	/**
	 * Map one foreign key onto the relation dialect and add its inverse.
	 *
	 * A multi-column key is skipped (v1 maps single-column keys only), as is
	 * a key whose target table is not introspected.
	 *
	 * @param TableForeignKey                     $key    The constraint and its owning table.
	 * @param array<string, array<string, mixed>> $tables The working records, keyed by table name (mutated).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function applyForeignKey(TableForeignKey $key, array &$tables): void {
		if (count($key->constraint->getLocalColumns()) !== 1) {
			$this->logger->info(
				sprintf('[DbalIntrospection] skipping multi-column foreign key on "%s" (v1 maps single-column FKs only)', $key->tableName)
			);
			return;
		}

		if (isset($tables[$this->foreignTableOf(key: $key)]) === false) {
			return;
		}

		$this->applyOwningSide(key: $key, tables: $tables);
		$this->applyInverseSide(key: $key, tables: $tables);
	}//end applyForeignKey()

	/**
	 * Type the local column of a single-column foreign key as a relation to the referenced schema.
	 *
	 * @param TableForeignKey                     $key    The constraint and its owning table.
	 * @param array<string, array<string, mixed>> $tables The working records, keyed by table name (mutated).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function applyOwningSide(TableForeignKey $key, array &$tables): void {
		$localColumn    = $this->localColumnOf(key: $key);
		$existingFormat = ($tables[$key->tableName]['properties'][$localColumn]['format'] ?? null);
		$tables[$key->tableName]['properties'][$localColumn] = $this->relationProperty(
			targetSlug: $tables[$this->foreignTableOf(key: $key)]['slug'],
			existingFormat: $existingFormat
		);
	}//end applyOwningSide()

	/**
	 * Add the inverse side of a single-column foreign key on the referenced schema,
	 * flagged `x-openregister-inverse` so a detail page does not list it as a field.
	 *
	 * @param TableForeignKey                     $key    The constraint and its owning table.
	 * @param array<string, array<string, mixed>> $tables The working records, keyed by table name (mutated).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function applyInverseSide(TableForeignKey $key, array &$tables): void {
		$localColumn = $this->localColumnOf(key: $key);
		$inverseName = $key->tableName . '_via_' . $localColumn;
		$tables[$this->foreignTableOf(key: $key)]['properties'][$inverseName] = [
			'type' => 'array',
			'items' => [
				'$ref' => $tables[$key->tableName]['slug'],
				'inversedBy' => $localColumn,
			],
			'objectConfiguration' => ['handling' => 'related-object'],
			// A derived relation, not a field: off the Data card and form (#2181).
			'x-openregister-inverse' => true,
		];
	}//end applyInverseSide()

	/**
	 * The local column of a single-column foreign key.
	 *
	 * @param TableForeignKey $key The constraint and its owning table.
	 *
	 * @return string The column name.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function localColumnOf(TableForeignKey $key): string {
		return array_values($key->constraint->getLocalColumns())[0];
	}//end localColumnOf()

	/**
	 * The short (unqualified) name of the table a foreign key references.
	 *
	 * @param TableForeignKey $key The constraint and its owning table.
	 *
	 * @return string The referenced table name.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function foreignTableOf(TableForeignKey $key): string {
		$name = $key->constraint->getForeignTableName();
		$pos  = strrpos($name, '.');
		if ($pos === false) {
			return $name;
		}

		return substr($name, ($pos + 1));
	}//end foreignTableOf()

	/**
	 * The owning side of a foreign key: the raw key, typed as a relation.
	 *
	 * A `format` is carried over only when the column's own type mapping
	 * produced one (e.g. GUID → uuid): external primary keys are commonly
	 * plain integers/strings with no JSON-Schema format, and relation
	 * resolution keys on $ref + handling.
	 *
	 * @param string $targetSlug     The referenced schema's slug.
	 * @param mixed  $existingFormat The column's mapped format, if any.
	 *
	 * @return array<string, mixed> The relation property.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function relationProperty(string $targetSlug, mixed $existingFormat): array {
		$relationProperty = [
			'type' => 'string',
			'$ref' => $targetSlug,
			'objectConfiguration' => ['handling' => 'related-object'],
		];

		if (is_string($existingFormat) === true && $existingFormat !== '') {
			$relationProperty['format'] = $existingFormat;
		}

		return $relationProperty;
	}//end relationProperty()

	/**
	 * List the foreign keys for a table, tolerating platforms/views that error.
	 *
	 * @param AbstractSchemaManager $schemaManager The schema manager.
	 * @param string $tableName The table name.
	 *
	 * @return array<int, TableForeignKey> The foreign-key constraints with their table (possibly empty).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function foreignKeysFor(AbstractSchemaManager $schemaManager, string $tableName): array {
		try {
			$constraints = array_values($schemaManager->listTableForeignKeys($tableName));
		} catch (Throwable $e) {
			return [];
		}

		return array_map(
			static fn (ForeignKeyConstraint $constraint): TableForeignKey => new TableForeignKey(tableName: $tableName, constraint: $constraint),
			$constraints
		);
	}//end foreignKeysFor()
}//end class
