<?php

/**
 * DeletedStatistics — the trash statistics and the top-deleters ranking.
 *
 * Counts the soft-deleted objects (total, today, this week, oldest age; read-scoped for a
 * non-admin) and ranks the users who deleted the most, most first.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTimeImmutable;

/**
 * The statistics half of the deleted controller.
 */
final class DeletedStatistics {
	/**
	 * How many users the top deleters list names at most.
	 *
	 * @var int
	 */
	private const TOP_DELETERS = 10;

	/**
	 * Constructor.
	 *
	 * @param DeletedControllerServices $services The deleted controller services.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeletedControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The bin's total, the last seven days, today and the oldest deletion,
	 * read-scoped (#4078), from one walk over the magic tables.
	 *
	 * The dedicated cross-table count is required: countAll() with no
	 * register/schema context returns 0 (it cannot pick a table). Each table's
	 * deleted markers are read once.
	 *
	 * @return array{total: int, since: array{week: int, today: int}, oldest: \DateTimeInterface|null} The counts.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 */
	public function deletedCounts(): array {
		$scoped = ($this->services->access->authorizer->isCurrentUserAdmin() === false);
		$today  = new DateTimeImmutable('today');

		return $this->services->store->objectEntityMapper->countDeletedSinceAcrossAllMagicTables(
			since: ['week' => $today->modify('-7 days'), 'today' => $today],
			_rbac: $scoped,
			_multitenancy: $scoped
		);
	}//end deletedCounts()

	/**
	 * The statistics body from the counts; an empty trash is 0 days old.
	 *
	 * @param array{total: int, since: array{week: int, today: int}, oldest: \DateTimeInterface|null} $counts The counts.
	 *
	 * @return array{totalDeleted: int, deletedToday: int, deletedThisWeek: int, oldestDays: int} The body, in response order.
	 */
	public function statisticsData(array $counts): array {
		$oldestDays = 0;
		if ($counts['oldest'] !== null) {
			$oldestDays = (int) $counts['oldest']->diff(new DateTimeImmutable())->days;
		}

		return [
			'totalDeleted' => $counts['total'],
			'deletedToday' => $counts['since']['today'],
			'deletedThisWeek' => $counts['since']['week'],
			'oldestDays' => $oldestDays,
		];
	}//end statisticsData()

	/**
	 * The users who deleted the most objects, most first, at most TOP_DELETERS of them.
	 *
	 * Users with the same count are ordered by name, so the list is stable.
	 *
	 * @param array<string, int> $byDeleter The deleted objects per deleting user.
	 *
	 * @return list<array{user: string, count: int}>
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function rankDeleters(array $byDeleter): array {
		$ranked = [];
		foreach ($byDeleter as $user => $count) {
			$ranked[] = ['user' => (string) $user, 'count' => $count];
		}

		usort(
			$ranked,
			static fn (array $left, array $right): int => [$right['count'], $left['user']] <=> [$left['count'], $right['user']]
		);

		return array_slice($ranked, 0, self::TOP_DELETERS);
	}//end rankDeleters()
}//end class
