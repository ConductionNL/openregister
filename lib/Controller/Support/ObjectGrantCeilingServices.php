<?php

/**
 * OpenRegister object grant ceiling services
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

use OCA\OpenRegister\Service\Authorization\GrantCeiling;
use OCP\IUserSession;

/**
 * What the grant ceiling check reads: the ceiling and the granter, each null when not wired.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class ObjectGrantCeilingServices {
	/**
	 * Bundle the services.
	 *
	 * @param GrantCeiling|null $ceiling     Refuses a grant beyond the granter's own rights (REQ-RAH-002).
	 * @param IUserSession|null $userSession The granter.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function __construct(
		public readonly ?GrantCeiling $ceiling = null,
		public readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()
}//end class
