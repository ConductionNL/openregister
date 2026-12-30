<?php

/**
 * OpenRegister file entity relations caller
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

use OCA\OpenRegister\Kernel\Contracts\Files\CallerFileRightsInterface;
use OCP\IUserSession;

/**
 * The caller of the file entity relations API and their rights on the file.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class FileEntityRelationsCaller {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession              $userSession The caller's session.
	 * @param CallerFileRightsInterface $fileAccess  Whether the caller may open the file.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly CallerFileRightsInterface $fileAccess,
	) {
	}//end __construct()
}//end class
