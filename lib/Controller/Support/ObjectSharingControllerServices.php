<?php

/**
 * OpenRegister object sharing controller services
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

use Psr\Log\LoggerInterface;

/**
 * The services of the object sharing API.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class ObjectSharingControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectSharingLookup        $lookup   Resolves the object and its register and schema.
	 * @param ObjectSharingWrites        $writes   Performs the checked share writes and the deny-list writes.
	 * @param LoggerInterface            $logger   Records unexpected failures.
	 * @param ObjectGrantCeilingServices $ceilings Refuses a grant beyond the granter's own rights (REQ-RAH-002).
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function __construct(
		public readonly ObjectSharingLookup $lookup,
		public readonly ObjectSharingWrites $writes,
		public readonly LoggerInterface $logger,
		public readonly ObjectGrantCeilingServices $ceilings = new ObjectGrantCeilingServices(),
	) {
	}//end __construct()
}//end class
