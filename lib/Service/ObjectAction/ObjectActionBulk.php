<?php

/**
 * A selection too large to run in one request becomes a bulk job.
 *
 * The job is created PREVIEWED: each member is rehearsed through the same
 * four checks a run makes, nothing is written, and the person sees how many
 * objects the action would apply to, skip or refuse before committing it at
 * `/api/bulk-jobs/{id}/commit`. Progress, retry and the audit row per member
 * are `bulk-action-jobs`' own.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

use OCA\OpenRegister\BulkAction\RunActionActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Service\BulkJob\BulkJobActionCall;
use OCA\OpenRegister\Service\BulkJob\BulkJobService;

/**
 * Starts the bulk job for a large selection.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
 */
class ObjectActionBulk implements ObjectActionBulkInterface {

	/**
	 * Constructor.
	 *
	 * @param BulkJobService          $jobs     Creates and previews the job.
	 * @param ObjectActionBulkRequest $requests Builds the job's request from the selection, as the signed-in user.
	 */
	public function __construct(
		private readonly BulkJobService $jobs,
		private readonly ObjectActionBulkRequest $requests,
	) {
	}//end __construct()

	/**
	 * Create the previewed job.
	 *
	 * @param ObjectActionSelection $selection The selection, its schema, and the register and schema as named.
	 * @param ObjectActionRequest   $request   The action key and the inputs.
	 *
	 * @return BulkJob The previewed job.
	 *
	 * @throws BulkJobRefusedException When the ceiling or a guard refuses the selection.
	 * @throws \InvalidArgumentException When nobody is signed in to run it as.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
	 */
	#[\Override]
	public function start(ObjectActionSelection $selection, ObjectActionRequest $request): BulkJob {
		$parameters = ['action' => $request->key, 'inputs' => $request->given, 'register' => $selection->register, 'schema' => $selection->schemaRef];

		return $this->create(selection: $selection, call: new BulkJobActionCall(actionId: RunActionActionInterface::ID, parameters: $parameters));
	}//end start()

	/**
	 * Create the previewed job that makes this call on every selected object, as the signed-in user.
	 *
	 * @param ObjectActionSelection $selection The selection, its schema, and the register as named.
	 * @param BulkJobActionCall     $call      The run-action call each member gets.
	 *
	 * @return BulkJob The previewed job.
	 *
	 * @throws BulkJobRefusedException When the ceiling or a guard refuses the selection.
	 * @throws \InvalidArgumentException When nobody is signed in to run it as.
	 */
	private function create(ObjectActionSelection $selection, BulkJobActionCall $call): BulkJob {
		return $this->jobs->createFromRequest(request: $this->requests->build(selection: $selection, call: $call));
	}//end create()
}//end class
