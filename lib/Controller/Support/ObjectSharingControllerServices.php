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

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Authorization\GrantCeiling;
use OCA\OpenRegister\Service\Rbac\ObjectDenyWriter;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The services of the object sharing API.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class ObjectSharingControllerServices {

	/**
	 * Resolves an object through the RBAC boundary.
	 *
	 * @var ObjectOperationsInterface
	 */
	public readonly ObjectOperationsInterface $objectService;

	/**
	 * Resolves the register and schema entities.
	 *
	 * @var SchemaCatalogInterface
	 */
	public readonly SchemaCatalogInterface $catalog;

	/**
	 * Records unexpected failures.
	 *
	 * @var LoggerInterface
	 */
	public readonly LoggerInterface $logger;

	/**
	 * Performs the checked writes.
	 *
	 * @var ObjectSharingServiceInterface
	 */
	public readonly ObjectSharingServiceInterface $sharing;

	/**
	 * Writes an object's own deny list (REQ-PPD-002).
	 *
	 * @var ObjectDenyWriter|null
	 */
	public readonly ?ObjectDenyWriter $denies;

	/**
	 * Refuses a grant beyond the granter's own rights (REQ-RAH-002).
	 *
	 * @var GrantCeiling|null
	 */
	public readonly ?GrantCeiling $ceiling;

	/**
	 * The granter.
	 *
	 * @var IUserSession|null
	 */
	public readonly ?IUserSession $userSession;

	/**
	 * Bundle the services.
	 *
	 * @param ObjectSharingReads  $reads  The object targets and the logger.
	 * @param ObjectSharingWrites $writes The grant stores and the granter.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function __construct(ObjectSharingReads $reads, ObjectSharingWrites $writes) {
		$this->objectService = $reads->targets->objectService;
		$this->catalog       = $reads->targets->catalog;
		$this->logger        = $reads->logger;
		$this->sharing       = $writes->stores->sharing;
		$this->denies        = $writes->stores->denies;
		$this->ceiling       = $writes->granter->ceiling;
		$this->userSession   = $writes->granter->userSession;
	}//end __construct()
}//end class
