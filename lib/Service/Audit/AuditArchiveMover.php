<?php

/**
 * AuditArchiveMover - moves old audit rows from the live table to the archive
 *
 * The setting `audit.archiveAfter` is an ISO 8601 duration; unset, empty or
 * unreadable means no archiving. Rows created before now minus that duration
 * move in batches, oldest first. The newest row of the trail never moves, so
 * the chain head stays in the live table (design D-2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use DateInterval;
use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\AuditArchiveAge;
use OCP\IAppConfig;

/**
 * Decides which audit rows are old enough to archive and moves them batch by batch.
 */
class AuditArchiveMover {

	/**
	 * The setting: an ISO 8601 duration after which a row is archived.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'audit.archiveAfter';

	/**
	 * Rows moved per batch.
	 *
	 * @var integer
	 */
	public const BATCH_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param AuditArchiveStore $store     Reads and moves the rows.
	 * @param IAppConfig        $appConfig Where the setting is stored.
	 */
	public function __construct(
		private readonly AuditArchiveStore $store,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The configured age, or null when archiving is off.
	 *
	 * @return DateInterval|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AuditArchiveAge::interval() is the pure check shared with the settings save.
	 */
	public function archiveAfter(): ?DateInterval {
		$period = trim($this->appConfig->getValueString('openregister', self::CONFIG_KEY, ''));
		if ($period === '') {
			return null;
		}

		// The same check as a settings save, so a zero-length age set past it (P0D) is off too.
		return AuditArchiveAge::interval(period: $period);
	}//end archiveAfter()

	/**
	 * Move every row older than the configured age, up to a number of batches.
	 *
	 * @param DateTimeImmutable $now        The moment the age counts back from.
	 * @param int               $maxBatches The most batches this run moves.
	 *
	 * @return int The number of rows moved.
	 */
	public function run(DateTimeImmutable $now, int $maxBatches=20): int {
		$age = $this->archiveAfter();
		$newestId = $this->store->newestLiveId();
		if ($age === null || $newestId === null) {
			return 0;
		}

		// The seal sweep rewrites every live row from the oldest unsealed one on,
		// so nothing at or above that row may move to the archive.
		$belowId = $newestId;
		$unsealed = $this->store->earliestUnsealedLiveId();
		if ($unsealed !== null && $unsealed < $belowId) {
			$belowId = $unsealed;
		}

		$cutoff = $now->sub($age);
		$moved = 0;
		for ($batch = 0; $batch < $maxBatches; $batch++) {
			$rows = $this->store->rowsCreatedBefore(cutoff: $cutoff, belowId: $belowId, limit: self::BATCH_SIZE);
			if ($rows === []) {
				break;
			}

			$this->store->move(rows: $rows);
			$moved += count($rows);
		}

		return $moved;
	}//end run()
}//end class
