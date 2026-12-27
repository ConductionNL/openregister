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
		return [
			'id'            => $schema->getId(),
			'uuid'          => $schema->getUuid(),
			'title'         => $schema->getTitle(),
			'version'       => $schema->getVersion(),
			'description'   => $schema->getDescription(),
			'summary'       => $schema->getSummary(),
			'required'      => $schema->getRequired(),
			'properties'    => $schema->getProperties(),
			'archive'       => $schema->getArchive(),
			'configuration' => $schema->getConfiguration(),
			'source'        => $schema->getSource(),
			'organisation'  => $schema->getOrganisation(),
			'owner'         => $schema->getOwner(),
			'created'       => $schema->getCreated()?->format('Y-m-d H:i:s'),
			'updated'       => $schema->getUpdated()?->format('Y-m-d H:i:s'),
		];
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
		$schema->setId($cachedData['id']);
		$schema->setUuid($cachedData['uuid']);
		$schema->setTitle($cachedData['title']);
		$schema->setVersion($cachedData['version']);
		$schema->setDescription($cachedData['description']);
		$schema->setSummary($cachedData['summary']);
		$schema->setRequired($cachedData['required']);
		$schema->setProperties($cachedData['properties']);
		$schema->setArchive($cachedData['archive']);
		$schema->setConfiguration($cachedData['configuration']);
		$schema->setSource($cachedData['source']);
		$schema->setOrganisation($cachedData['organisation']);
		$schema->setOwner($cachedData['owner']);

		$created = $this->dateOf(value: $cachedData['created'] ?? null);
		if ($created !== null) {
			$schema->setCreated($created);
		}

		$updated = $this->dateOf(value: $cachedData['updated'] ?? null);
		if ($updated !== null) {
			$schema->setUpdated($updated);
		}

		return $schema;
	}//end decode()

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
