<?php

/**
 * OpenRegister objects shared with me services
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
use Psr\Log\LoggerInterface;

/**
 * The services of the shared-with-me API.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */
final class ObjectsSharedWithMeServices {

	/**
	 * The signed-in caller.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $session;

	/**
	 * The object grants the caller holds.
	 *
	 * @var ObjectGrantResolverInterface
	 */
	public readonly ObjectGrantResolverInterface $grants;

	/**
	 * The granted objects the caller can still read, as rows.
	 *
	 * @var SharedWithMeRows
	 */
	public readonly SharedWithMeRows $rows;

	/**
	 * Logs a failed read without its data.
	 *
	 * @var LoggerInterface
	 */
	public readonly LoggerInterface $logger;

	/**
	 * Bundle the services.
	 *
	 * @param SharedWithMeCaller  $caller  The caller and their grants.
	 * @param SharedWithMeReading $reading The rows and the logger.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
	 */
	public function __construct(SharedWithMeCaller $caller, SharedWithMeReading $reading) {
		$this->session = $caller->session;
		$this->grants  = $caller->grants;
		$this->rows    = $reading->rows;
		$this->logger  = $reading->logger;
	}//end __construct()
}//end class
