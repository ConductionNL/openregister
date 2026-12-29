<?php

/**
 * The replies the trash's restore and destroy routes share: the 401 and 400 refusals of a bulk request, and the counts of a finished bulk request.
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
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The replies DeletedController and DeletedDestructionController share.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class DeletedBatchReplies {
	/**
	 * The verb a bulk outcome message uses, by the key its done count is reported under.
	 *
	 * @var array<string, string>
	 */
	private const BATCH_VERBS = [
		'restored' => 'Restored',
		'deleted'  => 'Permanently deleted',
	];

	/**
	 * The 401 of a request without a signed-in user.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function notAuthenticated(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Not authenticated'],
			statusCode: 401
		);
	}//end notAuthenticated()

	/**
	 * The 400 of a bulk request without object ids.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function noObjectIdsProvided(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'No object IDs provided',
			],
			statusCode: 400
		);
	}//end noObjectIdsProvided()

	/**
	 * The response of a finished bulk restore or destroy: what was done, what failed and what was not found.
	 *
	 * Every requested uuid the lookup found and the action did not finish counts as
	 * failed; every requested uuid the lookup did not find counts as failed and not found.
	 *
	 * @param array          $ids     The requested uuids.
	 * @param ObjectEntity[] $objects The rows the lookup found.
	 * @param integer        $done    How many of those rows the action finished.
	 * @param string         $doneKey The key the done count is reported under (`restored`, `deleted`).
	 *
	 * @return JSONResponse The counts and their message.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function batchReply(array $ids, array $objects, int $done, string $doneKey): JSONResponse {
		$notFound = $this->notFoundCount(ids: $ids, objects: $objects);
		$outcome  = new BatchOutcome(done: $done, failed: count($objects) - $done + $notFound, notFound: $notFound);

		return new JSONResponse(
			data: [
				'success' => true,
				$doneKey => $outcome->done,
				'failed' => $outcome->failed,
				'notFound' => $outcome->notFound,
				'message' => $outcome->message(verb: self::BATCH_VERBS[$doneKey]),
			]
		);
	}//end batchReply()

	/**
	 * How many requested uuids the lookup did not find.
	 *
	 * @param array          $ids     The requested uuids.
	 * @param ObjectEntity[] $objects The rows the lookup found.
	 *
	 * @return integer The count of requested uuids with no row.
	 */
	private function notFoundCount(array $ids, array $objects): int {
		$foundIds = [];
		foreach ($objects as $object) {
			$foundIds[] = $object->getUuid();
		}

		return count(array_diff($ids, $foundIds));
	}//end notFoundCount()
}//end class
