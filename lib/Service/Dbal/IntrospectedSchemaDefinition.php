<?php

/**
 * The Schema definition of one introspected table or view.
 *
 * Split out of DatabaseIntrospectionService, which keeps reading the source
 * and persisting; this class only serialises a working record.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dbal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dbal;

/**
 * Serialises a working table record into a Schema definition array.
 */
class IntrospectedSchemaDefinition {

	/**
	 * Serialise a working record into a Schema definition array.
	 *
	 * @param array<string, mixed> $record The working table record.
	 * @param bool $writable Whether the backing source currently allows writes.
	 *
	 * @return array<string, mixed> The schema definition for the mapper.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function definition(array $record, bool $writable): array {
		return [
			'title' => $record['title'],
			'slug' => $record['slug'],
			'properties' => $record['properties'],
			'required' => $record['required'],
			'configuration' => [
				'x-openregister-object-source' => [
					'provider' => DatabaseIntrospectionService::PROVIDER_ID,
					'readOnly' => $this->isReadOnlySchema(record: $record, writable: $writable),
					'config' => $this->objectSourceConfig(record: $record),
				],
			],
		];
	}//end definition()

	/**
	 * The provider config of a working record: source, table and id column, then the optional keys it carries.
	 *
	 * @param array<string, mixed> $record The working table record.
	 *
	 * @return array<string, mixed> The `config` block of the object-source annotation.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function objectSourceConfig(array $record): array {
		$config = [
			'sourceId' => $record['sourceId'],
			'table' => $record['table'],
			'idColumn' => $record['idColumn'],
		];

		return array_merge($config, $this->optionalSourceConfig(record: $record));
	}//end objectSourceConfig()

	/**
	 * The optional provider config keys of a working record: composite id columns, non-filterable columns, view flag.
	 *
	 * @param array<string, mixed> $record The working table record.
	 *
	 * @return array<string, mixed> The keys the record carries, in that order.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function optionalSourceConfig(array $record): array {
		$config = [];
		if ($record['idColumns'] !== null) {
			$config['idColumns'] = $record['idColumns'];
		}

		if (empty($record['nonFilterable']) === false) {
			$config['nonFilterable'] = $record['nonFilterable'];
		}

		if ($record['isView'] === true) {
			$config['isView'] = true;
		}

		return $config;
	}//end optionalSourceConfig()

	/**
	 * Whether the schema of a working record is read-only.
	 *
	 * Opt-in writes (design D2): tables of a writable source get
	 * `readOnly: false`; views are read-only ALWAYS. The write dispatch
	 * additionally re-verifies the Source's writable flag live, so a stale
	 * annotation can never authorize a write on its own.
	 *
	 * @param array<string, mixed> $record   The working table record.
	 * @param bool                 $writable Whether the backing source currently allows writes.
	 *
	 * @return bool True unless the source is writable and the record is a table.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function isReadOnlySchema(array $record, bool $writable): bool {
		return ($writable === true && $record['isView'] !== true) === false;
	}//end isReadOnlySchema()
}//end class
