<?php

/**
 * The tally of one sweep of the bin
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use DateTimeImmutable;

/**
 * The moment of the sweep, how many rows went and why each kept row stayed.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */
final class PurgeSweep {
	/**
	 * Rows purged so far.
	 *
	 * @var integer
	 */
	public int $purged = 0;

	/**
	 * Why each refused row stayed, by uuid.
	 *
	 * @var array<string, string>
	 */
	public array $refused = [];

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $now The moment of the sweep.
	 */
	public function __construct(
		public readonly DateTimeImmutable $now,
	) {
	}//end __construct()

	/**
	 * Count one row's outcome.
	 *
	 * @param string $uuid    The row.
	 * @param string $outcome purged, not-due or refused: <reason>.
	 *
	 * @return boolean Whether the row is still in the bin.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
	 */
	public function count(string $uuid, string $outcome): bool {
		if ($outcome === 'purged') {
			$this->purged++;
			return false;
		}

		if ($outcome !== 'not-due') {
			$this->refused[$uuid] = substr($outcome, strlen('refused: '));
		}

		return true;
	}//end count()

	/**
	 * The report the job logs.
	 *
	 * @return array{purged: int, refused: array<string, string>}
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
	 */
	public function report(): array {
		return ['purged' => $this->purged, 'refused' => $this->refused];
	}//end report()
}//end class
