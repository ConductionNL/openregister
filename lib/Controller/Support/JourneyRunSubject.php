<?php

/**
 * OpenRegister journey run subject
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

use OCA\OpenRegister\Service\Form\JourneyRunService;
use OCP\IUserSession;

/**
 * The journey run service and the subject who runs it.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
 */
final class JourneyRunSubject {
	/**
	 * Bundle the services.
	 *
	 * @param JourneyRunService $runs        Drives the run.
	 * @param IUserSession      $userSession The signed-in subject, when there is one.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
	 */
	public function __construct(
		public readonly JourneyRunService $runs,
		public readonly IUserSession $userSession,
	) {
	}//end __construct()
}//end class
