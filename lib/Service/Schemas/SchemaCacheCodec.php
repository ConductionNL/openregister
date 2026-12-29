<?php

/**
 * OpenRegister schema cache codec.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

namespace OCA\OpenRegister\Service\Schemas;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\Schema;

/**
 * Turns a schema into the array the schema cache stores, and back.
 *
 * Moved out of SchemaCacheHandler unchanged, so the handler keeps the cache
 * policy and this class keeps the row format. Not strict, like the handler,
 * which hands it the decoded JSON of a cache row.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class SchemaCacheCodec {
	/**
	 * The plain fields the cache stores, in cache order; the two dates follow them.
	 *
	 * @var list<string>
	 */
	private const FIELDS = [
		'id',
		'uuid',
		'title',
		'version',
		'description',
		'summary',
		'required',
		'properties',
		'archive',
		'configuration',
		'source',
		'organisation',
		'owner',
	];

	/**
	 * The cached form of a schema.
	 *
	 * Only fields Schema actually declares. `tags` and `register` used to be
	 * read here and neither is a property of Schema, so both calls fell
	 * through Entity::__call into "is not a valid attribute" and every cache
	 * write threw.
	 *
	 * @param Schema $schema The schema to serialize.
	 *
	 * @return array<string, mixed> The fields, in cache order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function encode(Schema $schema): array {
		$fields = [];
		foreach (self::FIELDS as $field) {
			$fields[$field] = $schema->{'get'.ucfirst($field)}();
		}

		$fields['created'] = $schema->getCreated()?->format('Y-m-d H:i:s');
		$fields['updated'] = $schema->getUpdated()?->format('Y-m-d H:i:s');

		return $fields;
	}//end encode()

	/**
	 * The schema a cached array describes.
	 *
	 * @param array<string, mixed> $cachedData The cached schema data.
	 *
	 * @return Schema The rebuilt schema.
	 *
	 * @throws Exception When a field is missing or a cached date does not parse.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function decode(array $cachedData): Schema {
		$schema = new Schema();
		foreach (self::FIELDS as $field) {
			$schema->{'set'.ucfirst($field)}($cachedData[$field]);
		}

		$this->restoreDates(schema: $schema, cachedData: $cachedData);

		return $schema;
	}//end decode()

	/**
	 * Sets the cached created and updated dates, when the cache holds them.
	 *
	 * @param Schema               $schema     The schema being rebuilt.
	 * @param array<string, mixed> $cachedData The cached schema data.
	 *
	 * @return void
	 *
	 * @throws Exception When a cached date does not parse.
	 */
	private function restoreDates(Schema $schema, array $cachedData): void {
		$created = $this->dateOf(value: $cachedData['created'] ?? null);
		if ($created !== null) {
			$schema->setCreated($created);
		}

		$updated = $this->dateOf(value: $cachedData['updated'] ?? null);
		if ($updated !== null) {
			$schema->setUpdated($updated);
		}
	}//end restoreDates()

	/**
	 * A cached date, or null when the cache holds none.
	 *
	 * @param mixed $value The cached `Y-m-d H:i:s` string, null or empty.
	 *
	 * @return DateTime|null The date.
	 *
	 * @throws Exception When the value does not parse.
	 */
	private function dateOf(mixed $value): ?DateTime {
		if ($value === null || $value === '') {
			return null;
		}

		return new DateTime($value);
	}//end dateOf()
}//end class
