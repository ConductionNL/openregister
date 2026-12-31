<?php

/**
 * OpenRegister view store services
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

use OCA\OpenRegister\Search\Service\ViewPresentationService;
use OCA\OpenRegister\Search\Service\ViewService;

/**
 * The saved views and how they are presented (kanban board, calendar).
 *
 * Split out of ViewsControllerServices (unit interfacing: its constructor took five parameters).
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */
final class ViewStoreServices {
	/**
	 * Bundle the services.
	 *
	 * @param ViewService             $viewService      The view service
	 * @param ViewPresentationService $viewPresentation The view presentation service
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	public function __construct(
		public readonly ViewService $viewService,
		public readonly ViewPresentationService $viewPresentation,
	) {
	}//end __construct()
}//end class
