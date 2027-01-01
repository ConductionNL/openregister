<?php

/**
 * The columns a rule's `match` keys may name.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Schema;

/**
 * Resolves a rule's `match` key to a column of one schema's magic table.
 *
 * A key is known when it names a column the table is built with: a metadata
 * column, a linked-type column the schema declares, or a declared property.
 * A dotted key reaches into a declared object property's JSON
 * ({@see NestedMatchPath}, openregister#1472).
 * Whatever a key holds, {@see columnOf()} answers only lowercase letters, digits
 * and underscores.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
class RuleColumns {

	/**
	 * The metadata columns of every magic table, as {@see \OCA\OpenRegister\Db\MagicMapper} builds them.
	 *
	 * @var array<int, string>
	 */
	public const METADATA = [
		'_id', '_uuid', '_slug', '_uri', '_version', '_register', '_schema', '_owner', '_organisation',
		'_application', '_folder', '_name', '_description', '_summary', '_image', '_size', '_schema_version',
		'_created', '_updated', '_last_user_activity', '_expires', '_files', '_relations', '_locked',
		'_authorization', '_validation', '_quality', '_not_supplied', '_deleted', '_archived', '_frozen', '_status', '_geo',
		'_retention', '_groups', '_tmlo',
	];

	/**
	 * The linked types that get a column, as {@see \OCA\OpenRegister\Db\MagicMapper} maps them.
	 *
	 * @var array<string, string>
	 */
	public const LINKED_TYPES = [
		'mail'     => '_mail',
		'contacts' => '_contacts',
		'notes'    => '_notes',
		'todos'    => '_todos',
		'calendar' => '_calendar',
		'talk'     => '_talk',
		'deck'     => '_deck',
	];

	/**
	 * Schema property entries the table builder does not turn into a column.
	 *
	 * @var array<int, string>
	 */
	private const NOT_COLUMNS = ['objectNameField', 'objectDescriptionField', 'objectSummaryField', 'required', '$schema', '$id'];

	/**
	 * What a property key has to look like to reach a column unchanged in meaning.
	 *
	 * @var string
	 */
	private const PROPERTY_KEY = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/D';

	/**
	 * Constructor.
	 *
	 * A table whose magic columns diverged from its schema, as when registers
	 * share a schema, may lack a declared property's column; `$tableHas` then
	 * says which columns the queried table really has (openregister#11364).
	 *
	 * @param Schema|null                $schema   The schema whose table is read; without one only metadata columns are known.
	 * @param string                     $prefix   The table alias with its dot, empty when unaliased.
	 * @param (\Closure(string): bool)|null $tableHas Whether the queried table has a column, by name; null judges by the schema alone.
	 */
	public function __construct(
		private readonly ?Schema $schema = null,
		public readonly string $prefix = '',
		private readonly ?\Closure $tableHas = null,
	) {
	}//end __construct()

	/**
	 * The column name a key renders to, for any key.
	 *
	 * @param string $key The `match` key.
	 *
	 * @return string The name, holding only lowercase letters, digits and underscores.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function columnOf(string $key): string {
		$name = (new RecordMetadataConditions())->columnKey(key: $key);
		$name = strtolower((string)preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name));
		$name = (string)preg_replace('/[^a-z0-9_]+/', '_', $name);

		return rtrim((string)preg_replace('/_+/', '_', $name), '_');
	}//end columnOf()

	/**
	 * Whether every key of a clause names a column of this table.
	 *
	 * @param array<int|string, mixed> $match The clause.
	 *
	 * @return bool True when the clause may compile.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function admits(array $match): bool {
		foreach ($match as $key => $value) {
			if (NestedMatchPath::isNested(key: (string)$key) === true) {
				if ($this->admitsNested(key: (string)$key, value: $value) === false) {
					return false;
				}

				continue;
			}

			if ($this->isKnown(key: (string)$key) === false) {
				return false;
			}
		}

		return true;
	}//end admits()

	/**
	 * Whether a save must refuse a condition on this key.
	 *
	 * Metadata keys are judged by {@see RecordMetadataConditions}. Without a
	 * schema, as for a register's rules, only the key's form can be judged.
	 *
	 * @param string $key The `match` key.
	 *
	 * @return bool True when the key is malformed or names no property of the schema.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function refusesAtSave(string $key): bool {
		if ($this->namesMetadata(key: $key) === true) {
			return false;
		}

		if (NestedMatchPath::isNested(key: $key) === true) {
			return $this->reachesJson(path: NestedMatchPath::parse(key: $key)) === false;
		}

		if (preg_match(self::PROPERTY_KEY, $key) !== 1) {
			return true;
		}

		return $this->schema !== null && $this->isDeclared(key: $key) === false;
	}//end refusesAtSave()

	/**
	 * Whether a key names a column of this table.
	 *
	 * @param string $key The `match` key.
	 *
	 * @return bool True when it does.
	 */
	private function isKnown(string $key): bool {
		if ($this->namesMetadata(key: $key) === true) {
			return in_array($this->columnOf(key: $key), $this->metadataColumns(), true);
		}

		return $this->isDeclared(key: $key)
			&& preg_match('/^[a-z0-9]/', $this->columnOf(key: $key)) === 1
			&& $this->tableHasColumn(key: $key) === true;
	}//end isKnown()

	/**
	 * Whether the queried table has the column a property key renders to.
	 *
	 * @param string $key The property key, or a nested path's root.
	 *
	 * @return bool True when it has, or when the table's columns are not known.
	 */
	private function tableHasColumn(string $key): bool {
		return $this->tableHas === null || ($this->tableHas)($this->columnOf(key: $key)) === true;
	}//end tableHasColumn()

	/**
	 * Whether a nested key and its condition may compile.
	 *
	 * @param string $key   The dotted `match` key.
	 * @param mixed  $value The condition.
	 *
	 * @return bool True when the path reaches into an object property and the condition is supported.
	 */
	private function admitsNested(string $key, mixed $value): bool {
		$path = NestedMatchPath::parse(key: $key);

		return NestedMatchPath::supports(value: $value) === true
			&& $this->reachesJson(path: $path) === true
			&& $this->tableHasColumn(key: $path->root) === true;
	}//end admitsNested()

	/**
	 * Whether a path's property is a plain object property of this schema, stored as JSON.
	 *
	 * Without a schema, as for a register's rules, no path is known.
	 *
	 * @param NestedMatchPath|null $path The parsed path, null when malformed.
	 *
	 * @return bool True when it is.
	 */
	private function reachesJson(?NestedMatchPath $path): bool {
		return $path !== null
			&& in_array($path->root, self::NOT_COLUMNS, true) === false
			&& preg_match('/^[a-z0-9]/', $this->columnOf(key: $path->root)) === 1
			&& NestedMatchPath::isJsonObject(config: ($this->schema?->getProperties()[$path->root] ?? null)) === true;
	}//end reachesJson()

	/**
	 * Whether a key has the form of a metadata key.
	 *
	 * @param string $key The `match` key.
	 *
	 * @return bool True when it does.
	 */
	private function namesMetadata(string $key): bool {
		return str_starts_with($key, '_') === true || str_starts_with($key, '@self.') === true;
	}//end namesMetadata()

	/**
	 * Whether the schema declares this key as a property the table has a column for.
	 *
	 * @param string $key The `match` key.
	 *
	 * @return bool True when it does.
	 */
	private function isDeclared(string $key): bool {
		return in_array($key, self::NOT_COLUMNS, true) === false
			&& is_array(($this->schema?->getProperties()[$key] ?? null)) === true;
	}//end isDeclared()

	/**
	 * The metadata columns of this table, the schema's linked types included.
	 *
	 * @return array<int, string> The columns.
	 */
	private function metadataColumns(): array {
		$linked = array_filter(
			self::LINKED_TYPES,
			fn (string $type): bool => in_array($type, ($this->schema?->getLinkedTypes() ?? []), true),
			ARRAY_FILTER_USE_KEY
		);

		return array_merge(self::METADATA, array_values($linked));
	}//end metadataColumns()
}//end class
