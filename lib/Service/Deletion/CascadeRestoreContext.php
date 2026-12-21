<?php

/**
 * The object being restored, the moment windows are judged at, and the objects its delete acted on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

/**
 * What every item of one cascade restore preview is classified against.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeRestoreContext {
	/**
	 * How long before the root's own deletion a dependant's deletion may lie and
	 * still count as the same act: the cascade runs before the root is stamped,
	 * and a large cascade takes longer than a second.
	 */
	public const CASCADE_SPAN_SECONDS = 300;

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity                $root  The object being restored.
	 * @param DateTimeImmutable           $now   The moment windows are judged at.
	 * @param array<string, ObjectEntity> $found The objects the delete acted on that still exist, keyed by uuid.
	 */
	public function __construct(
		public readonly ObjectEntity $root,
		public readonly DateTimeImmutable $now,
		public readonly array $found,
	) {
	}//end __construct()

	/**
	 * The object an audit entry names as it is now, or null when destroyed.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function objectOf(string $uuid): ?ObjectEntity {
		return ($this->found[$uuid] ?? null);
	}//end objectOf()

	/**
	 * Whether a dependant was deleted by the same act as the root.
	 *
	 * The dependant's deletion may lie up to CASCADE_SPAN_SECONDS before the
	 * root's (and a second after it, for clock rounding); a dependant deleted
	 * again by someone else afterwards falls outside that span.
	 *
	 * @param ObjectEntity $object The dependant.
	 *
	 * @return bool True when both deletions belong to one act; true as well when either moment is unrecorded.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function deletedWithRoot(ObjectEntity $object): bool {
		$dependantAt = self::deletedAt(object: $object);
		$rootAt      = self::deletedAt(object: $this->root);
		if ($dependantAt === null || $rootAt === null) {
			return true;
		}

		$offset = ($rootAt->getTimestamp() - $dependantAt->getTimestamp());

		return $offset >= -1 && $offset <= self::CASCADE_SPAN_SECONDS;
	}//end deletedWithRoot()

	/**
	 * The moment an object was soft-deleted, as its deletion metadata records it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return DateTimeImmutable|null The moment, or null when unrecorded or unreadable.
	 */
	private static function deletedAt(ObjectEntity $object): ?DateTimeImmutable {
		$value = (($object->getDeleted() ?? [])['deletedAt'] ?? null);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $e) {
			return null;
		}
	}//end deletedAt()
}//end class
