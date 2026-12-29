<?php

/**
 * OpenRegister photo links controller services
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
use OCA\OpenRegister\Service\Photos\PhotoExifServices;

/**
 * The services of the photo links API.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class PhotoLinksControllerServices {

	/**
	 * Backing service.
	 *
	 * @var PhotoLinkServiceInterface
	 */
	public readonly PhotoLinkServiceInterface $photoLinkService;

	/**
	 * OR object resolver.
	 *
	 * @var ObjectOperationsInterface
	 */
	public readonly ObjectOperationsInterface $objectService;

	/**
	 * Bundle the services.
	 *
	 * @param PhotoLinkBackends      $backends The link service and the object resolver.
	 * @param PhotoExifServices|null $exif     Finds a photo through a linked album and serves its EXIF; null without it.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function __construct(
		PhotoLinkBackends $backends,
		public readonly ?PhotoExifServices $exif = null,
	) {
		$this->photoLinkService = $backends->photoLinkService;
		$this->objectService    = $backends->objectService;
	}//end __construct()
}//end class
