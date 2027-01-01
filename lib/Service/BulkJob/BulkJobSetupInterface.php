<?php

/**
 * BulkJobSetupInterface: resolving and creating a bulk job.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Exception\BulkJobRefusedException;

/**
 * Resolve the action and selection of a bulk job, create it and commit it.
 */
interface BulkJobSetupInterface {

	/**
	 * The action a job runs: its id and its parameters.
	 *
	 * @param string               $actionId   The action to run.
	 * @param array<string, mixed> $parameters The action's parameters.
	 *
	 * @return BulkJobActionCall The call.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function actionCall(string $actionId, array $parameters): BulkJobActionCall;

	/**
	 * The objects a job runs on: the criteria, and the register and schema they live in.
	 *
	 * @param array<string, mixed> $criteria   Either `{"ids": [...]}` or `{"query": {...}}`.
	 * @param int|null             $registerId The register the selection lives in.
	 * @param int|null             $schemaId   The schema the selection lives in.
	 *
	 * @return BulkJobSelection The selection.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function selection(array $criteria, ?int $registerId, ?int $schemaId): BulkJobSelection;

	/**
	 * Create a job from what the operator asked for, rehearse it, and write nothing.
	 *
	 * @param BulkJobRequest $request The action, the selection, the actor and the reason.
	 *
	 * @return BulkJob The previewed job.
	 *
	 * @throws \InvalidArgumentException When the action, its parameters or the
	 *                                  register and schema do not resolve.
	 * @throws BulkJobRefusedException When the ceiling or a guard refuses the selection.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function createFromRequest(BulkJobRequest $request): BulkJob;

	/**
	 * Commit a previewed job: re-resolve, report the delta, queue the work.
	 *
	 * @param BulkJob $job The previewed job.
	 * @param string|null $justification A reason given at commit time.
	 *
	 * @return BulkJob The running job.
	 *
	 * @throws BulkJobRefusedException When the action needs a reason and has none.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function commit(BulkJob $job, ?string $justification = null): BulkJob;
}//end interface
