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

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\PartialObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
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
			$found = $this->sources->lookup->magicMapper->findAcross(find: new MagicIdentifierFind(identifier: (string)$child->getUuid()));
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
		// Object-plane read: the definition serves or authorises an object, it is not returned (register-schema-read-rbac).
		$childRegister = $this->sources->lookup->registerMapper->find((int)$child->getRegister(), _rbac: false);
		// Object-plane read: the definition serves or authorises an object, it is not returned (register-schema-read-rbac).
		$childSchema = $this->sources->lookup->schemaMapper->find((int)$child->getSchema(), _rbac: false);

		return new OwnedRecord(register: $childRegister, schema: $childSchema, object: $child, depth: $depth);
	}//end recordOf()

	/**
	 * The family a cascade would carry, breadth first, each member once, up to the depth cap.
	 *
	 * Lazy, so a refused member stops the walk before the next one is read.
	 *
	 * @param OwnedRecord $record   The record being handed over; its uuid and owner are known to be set.
	 * @param int         $maxDepth The depth at which the walk stops.
	 *
	 * @return \Generator<int, ObjectEntity> The members that share the record's owner.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function family(OwnedRecord $record, int $maxDepth): \Generator {
		$rootUuid = (string)$record->object->getUuid();
		$seen     = [$rootUuid => true];
		$frontier = [[$rootUuid, $record->depth, $maxDepth]];
		while ($frontier !== []) {
			$node = array_shift($frontier);
			foreach ($this->sameOwnerChildren(node: $node, owner: $record->previousOwner) as $child) {
				$childUuid = (string)$child->getUuid();
				if (self::firstVisit(seen: $seen, uuid: $childUuid) === true) {
					yield $child;
					$frontier[] = [$childUuid, ($node[1] + 1), $maxDepth];
				}
			}
		}
	}//end family()

	/**
	 * Mark a uuid as seen, and tell whether this was the first time.
	 *
	 * @param array<string, true> $seen The uuids seen so far; the uuid is added.
	 * @param string              $uuid The uuid.
	 *
	 * @return bool True when the uuid had not been seen before.
	 */
	private static function firstVisit(array &$seen, string $uuid): bool {
		if (isset($seen[$uuid]) === true) {
			return false;
		}

		$seen[$uuid] = true;
		return true;
	}//end firstVisit()

	/**
	 * The whole children of one family member that carry a uuid and share the owner; none at the depth cap.
	 *
	 * @param array{0: string, 1: int, 2: int} $node  The member's uuid, its depth and the depth cap.
	 * @param string|null                      $owner The owner the family shares.
	 *
	 * @return \Generator<int, ObjectEntity> The children.
	 */
	private function sameOwnerChildren(array $node, ?string $owner): \Generator {
		if ($node[1] >= $node[2]) {
			return;
		}

		foreach ($this->candidates(uuid: $node[0]) as $candidate) {
			$child = $this->whole(child: $candidate);
			if (self::isOwnedChild(child: $child, owner: $owner) === true) {
				yield $child;
			}
		}
	}//end sameOwnerChildren()

	/**
	 * Whether a child was read, carries a uuid and has the given owner.
	 *
	 * @param ObjectEntity|null $child The child, or null when it could not be read.
	 * @param string|null       $owner The owner.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true ObjectEntity $child
	 */
	private static function isOwnedChild(?ObjectEntity $child, ?string $owner): bool {
		return $child !== null && $child->getUuid() !== null && $child->getOwner() === $owner;
	}//end isOwnedChild()

	/**
	 * The child's schema, or null when it cannot be read.
	 *
	 * @param ObjectEntity $child The child.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function schemaOf(ObjectEntity $child): ?Schema {
		try {
			// Object-plane read: the definition serves or authorises an object, it is not returned (register-schema-read-rbac).
			return $this->sources->lookup->schemaMapper->find((int)$child->getSchema(), _rbac: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaOf()

	/**
	 * The record an identifier names, across all sources, or null when it has no register or schema.
	 *
	 * @param string $identifier The record's identifier.
	 *
	 * @return OwnedRecord|null The record with its register and schema.
	 *
	 * @throws Throwable When the lookup fails.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function recordNamed(string $identifier): ?OwnedRecord {
		$context  = $this->sources->lookup->magicMapper->findAcross(find: new MagicIdentifierFind(identifier: $identifier));
		$register = $context['register'];
		$schema   = $context['schema'];
		if (($register instanceof Register) === false || ($schema instanceof Schema) === false) {
			return null;
		}

		return new OwnedRecord(register: $register, schema: $schema, object: $context['object']);
	}//end recordNamed()

}//end class
