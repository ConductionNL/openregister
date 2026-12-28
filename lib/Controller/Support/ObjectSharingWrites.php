<?php

/**
 * OpenRegister object sharing writes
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

use OCA\OpenRegister\Service\Rbac\ObjectDenyWriter;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;

/**
 * The writes of the object sharing API: the checked share writes and the object's own deny list.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class ObjectSharingWrites {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectSharingServiceInterface $sharing Performs the checked writes.
	 * @param ObjectDenyWriter|null         $denies  Writes an object's own deny list (REQ-PPD-002).
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function __construct(
		public readonly ObjectSharingServiceInterface $sharing,
		public readonly ?ObjectDenyWriter $denies = null,
	) {
	}//end __construct()
}//end class
