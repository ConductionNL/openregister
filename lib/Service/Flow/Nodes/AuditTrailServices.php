<?php

/**
 * The services the audit-trail read leans on, bundled.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUserManager;

/**
 * The object reads and the account lookup an audit-trail read needs.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
final class AuditTrailServices
{
	/**
	 * Bundle the services.
	 *
	 * @param ObjectOperationsInterface $objects     Object reads (RBAC-enforcing) and the audit-trail read.
	 * @param IUserManager              $userManager Resolves the acting identity.
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly IUserManager $userManager,
	) {
	}//end __construct()
}//end class
