<?php

/**
 * OpenRegister object-action selection answers
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-the-actions-a-user-may-run-on-an-object-are-listed-in-one-place
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The answers an action run on a selection gives: the 202 and one summary row.
 */
final class ObjectActionSelectionAnswers {

	/**
	 * The 202 for a selection handed to a bulk job.
	 *
	 * @param array{action: string, id: int|string, job: array<string, mixed>} $accepted The action key, the job's id and the serialised job.
	 *
	 * @return JSONResponse 202 with the job and the link to commit it.
	 */
	public function jobAccepted(array $accepted): JSONResponse {
		return new JSONResponse(
			[
				'action' => $accepted['action'],
				'job' => $accepted['job'],
				'links' => ['commit' => '/api/bulk-jobs/' . $accepted['id'] . '/commit'],
			],
			Http::STATUS_ACCEPTED
		);
	}//end jobAccepted()

	/**
	 * The summary row of one run on a selected object.
	 *
	 * @param string               $id  The object's id.
	 * @param array<string, mixed> $one The run's status and body.
	 *
	 * @return array<string, mixed> The summary row.
	 */
	public function selectedRow(string $id, array $one): array {
		if ($one['status'] === Http::STATUS_OK || $one['status'] === Http::STATUS_ACCEPTED) {
			return [
				'id' => $id,
				'status' => 'succeeded',
				'run' => ($one['body']['run'] ?? null),
				'outcome' => ($one['body']['outcome'] ?? ($one['body']['status'] ?? null)),
			];
		}

		return ['id' => $id, 'status' => 'failed', 'reason' => (string)($one['body']['message'] ?? ($one['body']['error'] ?? 'refused'))];
	}//end selectedRow()

}//end class
