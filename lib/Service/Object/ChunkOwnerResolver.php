<?php

/**
 * ChunkOwnerResolver - the object a chunk hit belongs to
 *
 * Split out of ContentSearchHandler: resolves a keyword hit on a chunk to its
 * owning object, through the guards, and never lets a failure reach the caller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use Psr\Log\LoggerInterface;

/**
 * Resolves chunk hits to their owning objects.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class ChunkOwnerResolver {

	/**
	 * Constructor.
	 *
	 * @param ObjectFileRecordsInterface $fileMapper   File records, used to resolve a file chunk's owning object.
	 * @param MagicMapperInterface       $objectMapper Unified object mapper.
	 * @param LoggerInterface            $logger       Logger for DEBUG-level unresolvable-chunk diagnostics.
	 */
	public function __construct(
		private readonly ObjectFileRecordsInterface $fileMapper,
		private readonly MagicMapperInterface $objectMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve a single chunk hit to its owning {@see ObjectEntity}, per ZKN-CONTENT-002.
	 *
	 * `source_type='object'` chunks map to the object directly by id; `source_type='file'`
	 * chunks are resolved via {@see FileMapper::findOwningObjectUuid()}. Any failure
	 * (not found, RBAC denial, cross-tenant, unresolvable file->object join) is caught
	 * and logged at DEBUG level — never surfaced as an error to the caller.
	 *
	 * @param array               $hit    One row from {@see ChunkMapper::searchByKeyword()}.
	 * @param ContentSearchGuards $guards Whether RBAC and multitenancy apply.
	 *
	 * @return ObjectEntity|null The owning object, or null when it cannot be resolved.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function resolve(array $hit, ContentSearchGuards $guards): ?ObjectEntity {
		try {
			$identifier = $this->ownerIdentifier(hit: $hit);
			if ($identifier === null) {
				return null;
			}

			return $this->objectMapper->find(identifier: $identifier, _rbac: $guards->rbac, _multitenancy: $guards->multitenancy);
		} catch (\Throwable $e) {
			$this->logUnresolvableHit(hit: $hit, error: $e);
			return null;
		}
	}//end resolve()

	/**
	 * The identifier a chunk hit's owner is found by: the object's uuid (its id for a chunk stamped before the
	 * uuid key), or the uuid of the file's owner.
	 *
	 * @param array $hit One row from {@see ChunkMapper::searchByKeyword()}.
	 *
	 * @return int|string|null The identifier, or null when the hit names no owner.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	private function ownerIdentifier(array $hit): int|string|null {
		$entityId = ($hit['entity_id'] ?? null);
		if ($entityId === null || $entityId === '') {
			return null;
		}

		if (($hit['entity_type'] ?? 'file') === 'object') {
			return self::objectIdentifier(hit: $hit, entityId: $entityId);
		}

		return $this->fileMapper->findOwningObjectUuid(fileId: (int)$entityId);
	}//end ownerIdentifier()

	/**
	 * The identifier an object's chunk hit names its object by: the uuid, since the numeric id may name an object in
	 * another register/schema table too; the id for a chunk stamped before the uuid key.
	 *
	 * @param array      $hit      One row from {@see ChunkMapper::searchByKeyword()}.
	 * @param int|string $entityId The hit's numeric id.
	 *
	 * @return int|string The identifier.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	private static function objectIdentifier(array $hit, int|string $entityId): int|string {
		$uuid = ($hit['entity_uuid'] ?? null);
		if (is_string($uuid) === true && $uuid !== '') {
			return $uuid;
		}

		return (int)$entityId;
	}//end objectIdentifier()

	/**
	 * Log, at DEBUG, a chunk hit whose owner could not be resolved.
	 *
	 * @param array      $hit   One row from {@see ChunkMapper::searchByKeyword()}.
	 * @param \Throwable $error Why it could not be resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function logUnresolvableHit(array $hit, \Throwable $error): void {
		$this->logger->debug(
			message: '[ContentSearchHandler] Unable to resolve owning object for chunk hit; skipping',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'entityType' => ($hit['entity_type'] ?? 'file'),
				'entityId' => ($hit['entity_id'] ?? null),
				'error' => $error->getMessage(),
			]
		);
	}//end logUnresolvableHit()

	/**
	 * The resolved owners, without the unresolved ones and with each uuid once, in hit order.
	 *
	 * @param array<int, ObjectEntity|null> $owners The owner of each chunk hit, null when unresolved.
	 *
	 * @return ObjectEntity[] The distinct owners.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function distinct(array $owners): array {
		$distinct = [];
		foreach ($owners as $object) {
			$uuid = $object?->getUuid();
			if ($uuid !== null && isset($distinct[$uuid]) === false) {
				$distinct[$uuid] = $object;
			}
		}

		return array_values($distinct);
	}//end distinct()
}//end class
