<?php

/**
 * OpenRegister AnalyticsLinksController services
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
use OCA\OpenRegister\Service\AnalyticsLinkServiceInterface;
use OCA\OpenRegister\Service\AnalyticsReportDraft;
use OCP\IRequest;

/**
 * The collaborators of AnalyticsLinksController, wired by DI autowiring.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class AnalyticsLinksControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param AnalyticsLinkServiceInterface $analyticsLinkService Backing service.
	 * @param ObjectOperationsInterface $objectService OR object resolver.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function __construct(
		public readonly AnalyticsLinkServiceInterface $analyticsLinkService,
		public readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The report the request body asks to create: its name and optional type.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return AnalyticsReportDraft The draft; an empty name when the body names none.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function reportDraftFrom(IRequest $request): AnalyticsReportDraft {
		$type = $request->getParam('type');
		if ($type === null || $type === '') {
			return new AnalyticsReportDraft(name: (string)$request->getParam('name', ''));
		}

		return new AnalyticsReportDraft(name: (string)$request->getParam('name', ''), type: (int)$type);
	}//end reportDraftFrom()
}//end class
