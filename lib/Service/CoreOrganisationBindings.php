<?php

/**
 * Interface => service map of the organisation services in the Core area.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The organisation part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreOrganisationBindings {

	/**
	 * The organisation interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Service\Organisation\PromotionServiceInterface::class
			=> \OCA\OpenRegister\Service\Organisation\PromotionService::class,
		\OCA\OpenRegister\Service\Organisation\PromotionPackageReaderInterface::class
			=> \OCA\OpenRegister\Service\Organisation\PromotionPackageReader::class,
		\OCA\OpenRegister\Service\Organisation\OrganisationEditAuditorInterface::class
			=> \OCA\OpenRegister\Service\Organisation\OrganisationLifecycleAuditor::class,
		\OCA\OpenRegister\Service\OrganisationAccessInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Service\OrganisationActiveContextInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Service\OrganisationDefaultsInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Service\OrganisationJoinInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Service\OrganisationSystemUserInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Service\OrganisationServiceInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyActiveOrganisationInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyMembershipInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyUserOrganisationsInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyLookupInterface::class
			=> \OCA\OpenRegister\Service\OrganisationService::class,
	];
}//end class
