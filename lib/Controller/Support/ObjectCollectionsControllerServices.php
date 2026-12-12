<?php

/**
 * OpenRegister object collections controller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Collaboration\ObjectCollections;
use OCA\OpenRegister\Collaboration\ObjectMembership;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUserSession;

/**
 * Everything the object collections controller injects besides the request.
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md
 */
final class ObjectCollectionsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectOperationsInterface $objects     The object read path (RBAC and multitenancy on).
	 * @param ObjectCollections         $collections Reads the collections.
	 * @param IUserSession              $userSession The reader.
	 * @param ObjectMembership          $membership  Adds and removes the object, update right and audit included.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly ObjectCollections $collections,
		public readonly IUserSession $userSession,
		public readonly ObjectMembership $membership,
	) {
	}//end __construct()
}//end class
