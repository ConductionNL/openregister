<?php

/**
 * Interface => service map of the sharing services in the Core area.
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
 * The sharing part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreSharingBindings {

	/**
	 * The sharing interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Kernel\Contracts\AccessLinkNamesInterface::class
			=> \OCA\OpenRegister\Service\Sharing\AccessLinkNames::class,
		\OCA\OpenRegister\Service\Sharing\AccessLinkActsInterface::class
			=> \OCA\OpenRegister\Service\Sharing\AccessLinkActs::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\HeldAccessLinksInterface::class
			=> \OCA\OpenRegister\Service\Sharing\HeldAccessLinks::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkMintGuardInterface::class
			=> \OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard::class,
		\OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface::class
			=> \OCA\OpenRegister\Service\Sharing\AccessLinkService::class,
		\OCA\OpenRegister\Kernel\Contracts\ObjectAccessLinksInterface::class
			=> \OCA\OpenRegister\Service\Sharing\ObjectAccessLinks::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkSubjectInterface::class
			=> \OCA\OpenRegister\Service\Sharing\AccessLinkSubject::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DeclaredObjectLinkMintInterface::class
			=> \OCA\OpenRegister\Service\Sharing\DeclaredObjectLinkMint::class,
		\OCA\OpenRegister\Service\Sharing\SharePrincipalDeriverInterface::class
			=> \OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface::class
			=> \OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver::class,
	];
}//end class
