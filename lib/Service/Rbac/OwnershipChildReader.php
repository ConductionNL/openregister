<?php

/**
 * OpenRegister ownership child reader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\PartialObjectEntity;
use Throwable;

/**
 * Reads the child records an ownership handover cascades to: the related
 * records of a parent, each read whole, with its own register and schema.
 * The warnings keep the service's prefix, so the logs read as before.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipChildReader {
	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipSources $sources Where registers, schemas and objects are read.
	 * @param OwnershipLog     $log     Where a failed read is noted.
	 */
	public function __construct(
		private readonly OwnershipSources $sources,
		private readonly OwnershipLog $log,
	) {
	}//end __construct()

	/**
	 * The records that relate to a parent, or none when they cannot be read.
	 *
	 * @param string $uuid The parent's uuid.
	 *
	 * @return ObjectEntity[] The candidates.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function candidates(string $uuid): array {
		try {
			return $this->sources->lookup->magicMapper->findByRelationUsingRelationsColumn($uuid);
		} catch (Throwable $e) {
			$this->log->logger->warning(
				message: '[ObjectOwnershipService] Could not read the children of a record',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end candidates()

	/**
	 * The child as stored, read again when the relation lookup returned only some of its columns.
	 *
	 * The relation lookup answers partial rows without an owner, so the shared-owner
	 * test would never hold for them. The read applies the caller's access rules: a
	 * child the caller may not read is skipped.
	 *
	 * @param ObjectEntity $child The candidate from the relation lookup.
	 *
	 * @return ObjectEntity|null The whole child, or null when it cannot be read (logged).
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function whole(ObjectEntity $child): ?ObjectEntity {
		if (($child instanceof PartialObjectEntity) === false) {
			return $child;
		}

		try {
			$found = $this->sources->lookup->magicMapper->findAcrossAllSources(identifier: (string)$child->getUuid());
		} catch (Throwable $e) {
			$this->log->logger->warning(
				message: '[ObjectOwnershipService] Could not read a child record',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $child->getUuid(), 'exception' => get_class($e)]
			);
			return null;
		}

		return self::wholeObjectOf(found: $found);
	}//end whole()

	/**
	 * The whole object a cross-source lookup found, or null when it found none or only a partial row.
	 *
	 * @param array<string, mixed> $found The lookup's answer.
	 *
	 * @return ObjectEntity|null
	 */
	private static function wholeObjectOf(array $found): ?ObjectEntity {
		$object = ($found['object'] ?? null);
		if (($object instanceof ObjectEntity) === false || ($object instanceof PartialObjectEntity) === true) {
			return null;
		}

		return $object;
	}//end wholeObjectOf()

	/**
	 * A child record with its own register and schema resolved.
	 *
	 * @param ObjectEntity $child The child record.
	 * @param int $depth Its generation below the transferred record.
	 *
	 * @return OwnedRecord The child, ready to change hands.
	 *
	 * @throws Throwable When its register or schema cannot be found.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function recordOf(ObjectEntity $child, int $depth): OwnedRecord {
		$childRegister = $this->sources->lookup->registerMapper->find((int)$child->getRegister());
		$childSchema = $this->sources->lookup->schemaMapper->find((int)$child->getSchema());

		return new OwnedRecord(register: $childRegister, schema: $childSchema, object: $child, depth: $depth);
	}//end recordOf()
}//end class
