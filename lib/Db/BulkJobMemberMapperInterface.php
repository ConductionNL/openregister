<?php

/**
 * BulkJobMemberMapperInterface: what callers outside the Db component use of BulkJobMemberMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * The methods of BulkJobMemberMapper that callers outside the Db component use.
 *
 * Callers type against this interface and resolve it from the container; the
 * registrar binds it to BulkJobMemberMapper. The reads of one job's members are
 * their own role, BulkJobMemberReaderInterface, for callers that only read.
 */
interface BulkJobMemberMapperInterface extends BulkJobMemberReaderInterface {

	/**
	 * Count the members of a job per outcome.
	 *
	 * @param int $jobId The job id.
	 *
	 * @return array<string, int> Outcome name to count.
	 */
	public function countByOutcome(int $jobId): array;

	/**
	 * How many members the commit has walked so far.
	 *
	 * Members are walked in id order and the job's cursor holds the last one,
	 * so the count of members at or below it is the honest position: it does
	 * not move when a preview outcome changes, and it restarts when a retry
	 * resets the cursor, which is what that run actually did.
	 *
	 * @param int $jobId The job id.
	 * @param int $cursor The job's cursor.
	 *
	 * @return int The number of members walked.
	 */
	public function countWalked(int $jobId, int $cursor): int;

	/**
	 * Create a member from an array of values.
	 *
	 * @param array<string, mixed> $data The member values.
	 *
	 * @return BulkJobMember The persisted member.
	 */
	public function createFromArray(array $data): BulkJobMember;

	/**
	 * Find the next batch of members a commit still has to walk.
	 *
	 * Members that were actually WRITTEN are excluded, which is what makes a
	 * retry idempotent: a job that failed at member 300 of 400 resumes at 301
	 * rather than acting on the first 300 a second time (D-5). The test is
	 * `applied_at`, never the outcome column: a member the preview reports as
	 * "would apply" has not been written yet, and excluding it here would
	 * make the commit skip exactly the members it exists to act on.
	 *
	 * @param int      $jobId  The job id.
	 * @param IdCursor $cursor The members after this id, and the batch size.
	 *
	 * @return BulkJobMember[] The members still to walk.
	 */
	public function findPendingBatch(int $jobId, IdCursor $cursor): array;

	/**
	 * Persist a member's outcome, refreshing the updated timestamp.
	 *
	 * @param BulkJobMember $member The member to persist.
	 *
	 * @return BulkJobMember The updated member.
	 */
	public function save(BulkJobMember $member): BulkJobMember;
}//end interface
