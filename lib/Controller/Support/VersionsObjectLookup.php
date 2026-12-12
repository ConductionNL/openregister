<?php

/**
 * OpenRegister VersionsController object lookup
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

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUserSession;

/**
 * How VersionsController finds the caller and the object a route names, wired by DI autowiring.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
final class VersionsObjectLookup {
	/**
	 * Bundle the lookups.
	 *
	 * @param RegisterMapperInterface   $registers   Resolves the register.
	 * @param SchemaMapperInterface     $schemas     Resolves the schema.
	 * @param ObjectOperationsInterface $objects     Reads the object under the caller's RBAC.
	 * @param IUserSession              $userSession The caller.
	 */
	public function __construct(
		public readonly RegisterMapperInterface $registers,
		public readonly SchemaMapperInterface $schemas,
		public readonly ObjectOperationsInterface $objects,
		public readonly IUserSession $userSession,
	) {
	}//end __construct()
}//end class
