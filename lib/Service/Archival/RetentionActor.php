<?php

/**
 * OpenRegister Retention Actor
 *
 * Who acts on a record's retention: the current user, or 'system'.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use DateTime;
use OCP\IUserSession;

/**
 * The user a hold or a destruction list is recorded under.
 *
 * Moved out of RetentionService, which stamps holds and lists with it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class RetentionActor {

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession Current user session.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The current user's ID, or 'system' when no user is logged in.
	 *
	 * @return string The user ID
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function userIdOrSystem(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'system';
		}

		return $user->getUID();
	}//end userIdOrSystem()

	/**
	 * Who places or releases a hold, and when: the current user, or 'system'.
	 *
	 * @return HoldStamp The stamp
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function holdStamp(): HoldStamp {
		return new HoldStamp(userId: $this->userIdOrSystem(), now: (new DateTime())->format('c'));
	}//end holdStamp()
}//end class
