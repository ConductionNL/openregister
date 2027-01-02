<?php

/**
 * Interface => service map of the federation services in the Core area.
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
 * The federation part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreFederationBindings {

	/**
	 * The federation interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Service\Federation\ShareGrantorInterface::class
			=> \OCA\OpenRegister\Service\Federation\ShareGrantor::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\FederationShareGrantorInterface::class
			=> \OCA\OpenRegister\Service\Federation\ShareGrantor::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\FederationShareLifetimeInterface::class
			=> \OCA\OpenRegister\Service\Federation\ShareLifetime::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface::class
			=> \OCA\OpenRegister\Service\Federation\CreatorPropertyFilter::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ShareExpiryInterface::class
			=> \OCA\OpenRegister\Service\Federation\ShareLifetime::class,
	];
}//end class
