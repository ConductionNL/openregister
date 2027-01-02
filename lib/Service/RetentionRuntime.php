<?php

/**
 * OpenRegister Retention runtime
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-objects-must-carry-mdto-compliant-archival-metadata-in-the-retention-field
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Who the retention service acts for and where it reports: the user session and the logger.
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-objects-must-carry-mdto-compliant-archival-metadata-in-the-retention-field
 */
final readonly class RetentionRuntime {

	/**
	 * Bundle the collaborators.
	 *
	 * @param IUserSession    $userSession Current user session.
	 * @param LoggerInterface $logger      Logger.
	 */
	public function __construct(
		public IUserSession $userSession,
		public LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
