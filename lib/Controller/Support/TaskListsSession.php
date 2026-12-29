<?php

/**
 * OpenRegister task lists session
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

use OCP\IL10N;
use OCP\IUserSession;

/**
 * The session user of the task lists API and the translator of its messages.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TaskListsSession {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession|null $userSession The session user.
	 * @param IL10N|null        $l10n        Names a new list in the user's language.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function __construct(
		public readonly ?IUserSession $userSession = null,
		public readonly ?IL10N $l10n = null,
	) {
	}//end __construct()
}//end class
