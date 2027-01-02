<?php

/**
 * Interface => service map of the API version services in the Core area.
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
 * The API version part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreApiVersionBindings {

	/**
	 * The API version interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Service\ApiVersion\ApiCapabilitiesServiceInterface::class
			=> \OCA\OpenRegister\Service\ApiVersion\ApiCapabilitiesService::class,
		\OCA\OpenRegister\Kernel\Contracts\UploadCeilingInterface::class
			=> \OCA\OpenRegister\Service\ApiVersion\ApiCapabilitiesService::class,
		\OCA\OpenRegister\Service\ApiVersion\ApiContractServiceInterface::class
			=> \OCA\OpenRegister\Service\ApiVersion\ApiContractService::class,
		\OCA\OpenRegister\Service\ApiVersion\ApiVersionCatalogueInterface::class
			=> \OCA\OpenRegister\Service\ApiVersion\ApiVersionCatalogue::class,
		\OCA\OpenRegister\Service\ApiVersion\ApiVersionNegotiatorInterface::class
			=> \OCA\OpenRegister\Service\ApiVersion\ApiVersionNegotiator::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface::class
			=> \OCA\OpenRegister\Service\ApiVersion\ApiVersions::class,
	];
}//end class
