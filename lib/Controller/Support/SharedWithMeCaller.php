<?php

/**
 * OpenRegister shared with me caller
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

use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCP\IUserSession;

/**
 * The signed-in caller and the object grants they hold.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */
final class SharedWithMeCaller {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession                 $session The signed-in caller.
	 * @param ObjectGrantResolverInterface $grants  The object grants the caller holds.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
	 */
	public function __construct(
		public readonly IUserSession $session,
		public readonly ObjectGrantResolverInterface $grants,
	) {
	}//end __construct()
}//end class
