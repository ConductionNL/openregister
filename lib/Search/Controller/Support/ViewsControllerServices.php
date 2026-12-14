<?php

/**
 * OpenRegister views controller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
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

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Search\Service\ViewPresentationService;
use OCA\OpenRegister\Search\Service\ViewService;
use Psr\Log\LoggerInterface;

/**
 * The services of the saved-views API.
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */
final class ViewsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ViewService             $viewService             The view service
	 * @param ViewPresentationService $viewPresentation        The view presentation service
	 * @param LoggerInterface         $logger                  Logger for error tracking
	 * @param ViewerReachInterface    $viewers                 Resolves the caller and their reach (Core port)
	 * @param ViewAlertsInterface     $alerts                  Reads the count alert a request body declares (Core port)
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	public function __construct(
		public readonly ViewService $viewService,
		public readonly ViewPresentationService $viewPresentation,
		public readonly LoggerInterface $logger,
		public readonly ViewerReachInterface $viewers,
		public readonly ViewAlertsInterface $alerts,
	) {
	}//end __construct()
}//end class
