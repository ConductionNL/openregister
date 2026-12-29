<?php

/**
 * OpenRegister photo links: the link service and the object resolver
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\PhotoLinkServiceInterface;

/**
 * The backing link service and the OR object resolver of the photo links API.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final readonly class PhotoLinkBackends {

	/**
	 * Bundle the services.
	 *
	 * @param PhotoLinkServiceInterface $photoLinkService Backing service.
	 * @param ObjectOperationsInterface $objectService    OR object resolver.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function __construct(
		public PhotoLinkServiceInterface $photoLinkService,
		public ObjectOperationsInterface $objectService,
	) {
	}//end __construct()
}//end class
