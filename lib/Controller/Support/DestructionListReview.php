<?php

/**
 * DestructionListReview
 *
 * The statuses in which a destruction list is under review, and why a
 * rejection of one cannot proceed.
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The review state of a destruction list.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class DestructionListReview {

	/**
	 * Statuses in which a destruction list can be approved or rejected.
	 *
	 * @var list<string>
	 */
	public const REVIEWABLE_STATUSES = ['in_review', 'awaiting_second_approval'];

	/**
	 * Why a rejection cannot proceed: no reason given, or a list that is not under review.
	 *
	 * @param ObjectEntity $listObject The destruction list object
	 * @param mixed        $reason     The rejection reason from the request
	 *
	 * @return JSONResponse|null The refusal, or null when the rejection may proceed
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function rejectionRefusal(ObjectEntity $listObject, mixed $reason): ?JSONResponse {
		if (empty($reason) === true) {
			return new JSONResponse(['error' => 'Rejection reason is required'], 400);
		}

		$listData = $listObject->getObject();
		if (in_array($listData['status'] ?? '', self::REVIEWABLE_STATUSES, true) === false) {
			return new JSONResponse(['error' => 'Destruction list is not in reviewable status'], 409);
		}

		return null;
	}//end rejectionRefusal()
}//end class
