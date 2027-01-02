<?php

/**
 * OpenRegister archival review desk
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Records a reviewer's answer on one destruction-list entry.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalReviewDesk {
	use ArchivalRepliesTrait;

	/**
	 * Reads the entry an answer is about.
	 *
	 * @var ArchivalEntryReads
	 */
	private readonly ArchivalEntryReads $entries;

	/**
	 * Reads the answer from the request.
	 *
	 * @var ArchivalAnswerChecks
	 */
	private readonly ArchivalAnswerChecks $checks;

	/**
	 * Records the answer.
	 *
	 * @var ArchivalAnswerRecorder
	 */
	private readonly ArchivalAnswerRecorder $recorder;

	/**
	 * Constructor.
	 *
	 * @param ArchivalAccessInterface    $access   Who is calling, and the audit line.
	 * @param ArchivalControllerServices $services The archival controller services.
	 */
	public function __construct(
		private readonly ArchivalAccessInterface $access,
		ArchivalControllerServices $services,
	) {
		$this->entries = new ArchivalEntryReads(access: $access, services: $services);
		$this->checks = new ArchivalAnswerChecks(services: $services);
		$this->recorder = new ArchivalAnswerRecorder(access: $access, services: $services);
	}//end __construct()

	/**
	 * Record the signed-in reviewer's answer on one entry.
	 *
	 * @param ArchivalEntryRoute $route   The list and the entry.
	 * @param IRequest           $request The request, carrying the answer.
	 *
	 * @return JSONResponse The decision and the entry, or the refusal.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function decideEntryFor(ArchivalEntryRoute $route, IRequest $request): JSONResponse {
		$userId = $this->access->currentUserId();
		if ($userId === null) {
			return self::notAuthenticated();
		}

		$read = $this->entries->readFor(route: $route, userId: $userId);
		if ($read instanceof JSONResponse) {
			return $read;
		}

		return $this->recorder->record(
			target: new ArchivalReviewEntry(list: $read['list'], entryId: $route->entryId, listData: $read['listData']),
			asked: $this->checks->readAnswer(userId: $userId, request: $request)
		);
	}//end decideEntryFor()
}//end class
