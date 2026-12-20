<?php

/**
 * OpenRegister schema cache codec
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use DateInterval;
use DateTime;
use Exception;
use OCA\OpenRegister\Db\Schema;
use Psr\Log\LoggerInterface;

/**
 * A schema as the data of a schema-cache row, and back: only the fields
 * Schema declares, dates as `Y-m-d H:i:s`; and the row itself, with its expiry. A row that cannot be rebuilt is
 * logged and read as a miss. Split out of SchemaCacheHandler.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class SchemaCacheCodec {
	/**
	 * Hold the logger.
	 *
	 * @param LoggerInterface $logger Logs a row that cannot be rebuilt.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Serialize schema object for caching
	 *
	 * @param Schema $schema The schema to serialize
	 *
	 * @return (array|int|mixed|null|string)[] Serialized schema data
	 *
	 * @psalm-return array{
	 *     id: int,
	 *     uuid: null|string,
	 *     title: null|string,
	 *     version: null|string,
	 *     description: null|string,
	 *     summary: null|string,
	 *     required: array|null,
	 *     properties: array|null,
	 *     archive: array|null,
	 *     configuration: array|null,
	 *     source: null|string,
	 *     organisation: null|string,
	 *     owner: null|string,
	 *     created: null|string,
	 *     updated: null|string
	 * }
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function encode(Schema $schema): array {
		// Only fields Schema actually declares. `tags` and `register` used to
		// be read here and neither is a property of Schema, so both calls fell
		// through Entity::__call into "is not a valid attribute" and every
		// cache write threw. The test could not see it: its Schema double
		// declared both with addMethods(), which invents the accessor on the
		// mock instead of consulting the class.
		return array_merge(
			[
				'id'          => $schema->getId(),
				'uuid'        => $schema->getUuid(),
				'title'       => $schema->getTitle(),
				'version'     => $schema->getVersion(),
				'description' => $schema->getDescription(),
				'summary'     => $schema->getSummary(),
			],
			$this->body(schema: $schema)
		);
	}//end encode()

	/**
	 * The cached fields of a schema after its identity and texts.
	 *
	 * @param Schema $schema The schema to serialize.
	 *
	 * @return array<string, mixed> The fields, in cache order.
	 */
	private function body(Schema $schema): array {
		return [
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
	}//end body()

	/**
	 * Reconstruct schema object from cached data
	 *
	 * @param array<string, mixed> $cachedData The cached schema data
	 *
	 * @return Schema|null The reconstructed schema or null if reconstruction fails
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Multiple property assignments from cache data
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Multiple conditional property assignments
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function decode(array $cachedData): ?Schema {
		try {
			$schema = new Schema();
			$this->applyFields(schema: $schema, cachedData: $cachedData);
			$this->applyDates(schema: $schema, cachedData: $cachedData);
			return $schema;
		} catch (Exception $e) {
			$this->logger->error(
				message: '[SchemaCacheHandler] Failed to reconstruct schema from cache',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $cachedData['id'] ?? 'unknown', 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end decode()

	/**
	 * Set the scalar and array fields of a cached schema.
	 *
	 * @param Schema               $schema     The schema being rebuilt.
	 * @param array<string, mixed> $cachedData The cached schema data.
	 *
	 * @return void
	 */
	private function applyFields(Schema $schema, array $cachedData): void {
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
	}//end applyFields()

	/**
	 * Set the created and updated dates of a cached schema, when the cache holds them.
	 *
	 * @param Schema               $schema     The schema being rebuilt.
	 * @param array<string, mixed> $cachedData The cached schema data.
	 *
	 * @return void
	 *
	 * @throws Exception When a cached date does not parse.
	 */
	private function applyDates(Schema $schema, array $cachedData): void {
		$createdValue = $cachedData['created'] ?? null;
		if ($createdValue !== null && $createdValue !== '') {
		$schema->setCreated(new DateTime($createdValue));
		}

		$updatedValue = $cachedData['updated'] ?? null;
		if ($updatedValue !== null && $updatedValue !== '') {
		$schema->setUpdated(new DateTime($cachedData['updated']));
		}
	}//end applyDates()

	/**
	 * The row that holds one piece of cached data, stamped with the time of writing.
	 *
	 * @param SchemaCacheSlot $slot The schema and cache key the data is cached under.
	 * @param mixed           $data The data to cache.
	 *
	 * @return array<string, mixed> The row: schema_id, cache_key, cache_data and now.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function row(SchemaCacheSlot $slot, mixed $data): array {
		return [
			'schema_id'  => $slot->schemaId,
			'cache_key'  => $slot->cacheKey,
			'cache_data' => json_encode($data),
			'now'        => new DateTime(),
		];
	}//end row()

	/**
	 * When an entry written now expires.
	 *
	 * @param DateTime $now The write time.
	 * @param int      $ttl The TTL in seconds; 0 or less never expires.
	 *
	 * @return DateTime|null The expiry, or null for none.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function expiresAt(DateTime $now, int $ttl): ?DateTime {
		if ($ttl <= 0) {
			return null;
		}

		return (clone $now)->add(new DateInterval("PT{$ttl}S"));
	}//end expiresAt()
}//end class
