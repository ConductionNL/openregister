<?php

/**
 * OpenRegister MembershipChecks
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Collaboration
 * @package  OCA\OpenRegister\Collaboration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Collaboration;

use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;

/**
 * The two checks before an object's collection membership changes: whether its schema joins collections, and whether the actor may update it.
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
 */
final readonly class MembershipChecks {
	/**
	 * Bundle the checks.
	 *
	 * @param ObjectResourceProvider      $provider Says whether the object's schema joins collections.
	 * @param ObjectUpdateRightsInterface $rights   Answers whether the actor may update the object.
	 */
	public function __construct(
		public ObjectResourceProvider $provider,
		public ObjectUpdateRightsInterface $rights,
	) {
	}//end __construct()
}//end class
