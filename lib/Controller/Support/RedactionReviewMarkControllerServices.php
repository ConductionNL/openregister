<?php

/**
 * OpenRegister redaction review mark controller services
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
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\RedactionReviewMarkMapper;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCP\ISession;
use OCP\IUserSession;

/**
 * The services the review mark API reads the caller, the file and its detections through.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.2
 */
final class RedactionReviewMarkControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession                  $userSession The signed-in person.
	 * @param ISession                      $session     The session, to tell an app-password login apart.
	 * @param CallerFileAccess              $fileAccess  Whether the caller may read the file.
	 * @param EntityRelationMapperInterface $relations   The file's detections.
	 * @param RedactionReviewMarkMapper     $marks       Where marks are kept.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.2
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly ISession $session,
		public readonly CallerFileAccess $fileAccess,
		public readonly EntityRelationMapperInterface $relations,
		public readonly RedactionReviewMarkMapper $marks,
	) {
	}//end __construct()
}//end class
