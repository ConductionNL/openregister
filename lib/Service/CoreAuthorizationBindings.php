<?php

/**
 * Interface => service map of the authorization services in the Core area.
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
 * The authorization part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreAuthorizationBindings {

	/**
	 * The authorization interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Service\Authorization\DeclaredGroupInventoryInterface::class
			=> \OCA\OpenRegister\Service\Authorization\DeclaredGroupInventoryService::class,
		\OCA\OpenRegister\Service\Authorization\GrantableRightsIndexInterface::class
			=> \OCA\OpenRegister\Service\Authorization\GrantableRightsIndex::class,
		\OCA\OpenRegister\Service\Authorization\ActingHumanGuardInterface::class
			=> \OCA\OpenRegister\Service\Authorization\ActingHumanGuard::class,
		\OCA\OpenRegister\Service\Authorization\AppPasswordIssuerInterface::class
			=> \OCA\OpenRegister\Service\Authorization\NextcloudAppPasswordIssuer::class,
		\OCA\OpenRegister\Kernel\Contracts\ActingHumanRecordInterface::class
			=> \OCA\OpenRegister\Service\Authorization\ActingHumanContext::class,
		\OCA\OpenRegister\Service\Authorization\GroupReconcilerInterface::class
			=> \OCA\OpenRegister\Service\Authorization\GroupReconciler::class,
		\OCA\OpenRegister\Kernel\Contracts\DeclaredGroupsReconcileInterface::class
			=> \OCA\OpenRegister\Service\Authorization\GroupReconciler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DeclaredGroupCollectorInterface::class
			=> \OCA\OpenRegister\Service\Authorization\RbacGroupCollector::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DeclaredGroupProvisionerInterface::class
			=> \OCA\OpenRegister\Service\Authorization\GroupProvisioner::class,
	];
}//end class
