<?php

/**
 * FlowTimerMomentsInterface: the reads of calculation moments on the timer table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\FlowTimer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\FlowTimer;

use DateTimeInterface;
use OCA\OpenRegister\Db\FlowTimer;

/**
 * Calculation moments are timer rows with purpose `moment`. They are read only
 * through these methods; the reads the legal timers make leave them out.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
interface FlowTimerMomentsInterface {

	/**
	 * Armed moments whose instant has passed, oldest first, bounded.
	 *
	 * @param DateTimeInterface $now   The worker instant.
	 * @param int               $limit The batch limit.
	 *
	 * @return array<int, FlowTimer> The due moments.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function findDueMoments(DateTimeInterface $now, int $limit): array;

	/**
	 * Every moment of one object, in any state, oldest first.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<int, FlowTimer> The object's moments.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function findMomentsOf(string $objectUuid): array;

	/**
	 * Delete an object's moments, or only the one for one subject (`calc:<name>`, `rule:<key>`).
	 *
	 * Only rows with purpose `moment` are deleted; a legal timer of the same object is never touched.
	 *
	 * @param string      $objectUuid The object's uuid.
	 * @param string|null $subject    The moment's subject, or null for all of the object's moments.
	 *
	 * @return int How many rows were deleted.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function deleteMoments(string $objectUuid, ?string $subject = null): int;
}//end interface
