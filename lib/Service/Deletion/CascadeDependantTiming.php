<?php

/**
 * Answers the two time questions about a dependant a delete soft-deleted.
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
 * Whether a dependant was deleted in the same act as the root, and whether its recovery window has closed.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeDependantTiming {
	/**
	 * Constructor.
	 *
	 * @param DeletedObjectAuthorizerInterface $authorizer Resolves each object's schema.
	 * @param DeletionWindowService            $windows    The recovery window of each dependant.
	 */
	public function __construct(
		private readonly DeletedObjectAuthorizerInterface $authorizer,
		private readonly DeletionWindowService $windows,
	) {
	}//end __construct()

	/**
	 * Whether a dependant's deletion belongs to the root's: within the cascade span before it.
	 *
	 * Without a timestamp on either side the row is the only evidence, so it counts.
	 *
	 * @param ObjectEntity $object The dependant.
	 * @param ObjectEntity $root   The deleted root.
	 *
	 * @return bool True when it was deleted in the same act.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function deletedWith(ObjectEntity $object, ObjectEntity $root): bool {
		$dependantAt = self::deletedAt(object: $object);
		$rootAt      = self::deletedAt(object: $root);
		if ($dependantAt === null || $rootAt === null) {
			return true;
		}

		$offset = ($rootAt->getTimestamp() - $dependantAt->getTimestamp());

		return $offset >= -1 && $offset <= CascadeRestoreService::CASCADE_SPAN_SECONDS;
	}//end deletedWith()

	/**
	 * Whether the dependant's recovery window has closed.
	 *
	 * @param ObjectEntity      $object The dependant.
	 * @param DateTimeImmutable $now    The moment of judgement.
	 *
	 * @return bool True when it may be destroyed already.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function windowPassed(ObjectEntity $object, DateTimeImmutable $now): bool {
		$window = $this->windows->windowOf(
			query: new DeletionWindowQuery(object: $object, schema: $this->authorizer->resolveSchema(object: $object), now: $now)
		);

		return $window !== null && $window->destroyableFrom() <= $now;
	}//end windowPassed()

	/**
	 * When an object was soft-deleted, from its deletion stamp.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return DateTimeImmutable|null The moment, or null without a readable stamp.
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
