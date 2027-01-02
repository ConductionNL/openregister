<?php

/**
 * Interface => service map of the register services in the Core area.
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
 * The register part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreRegisterBindings {

	/**
	 * The register interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface::class
			=> \OCA\OpenRegister\Service\Registers\EntityEventPublisher::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\AppEntityEventsInterface::class
			=> \OCA\OpenRegister\Service\Registers\EntityEventPublisher::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\ApplicationEventsInterface::class
			=> \OCA\OpenRegister\Service\Registers\EntityEventPublisher::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\ConfigurationEventsInterface::class
			=> \OCA\OpenRegister\Service\Registers\EntityEventPublisher::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\OrganisationEventsInterface::class
			=> \OCA\OpenRegister\Service\Registers\EntityEventPublisher::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface::class
			=> \OCA\OpenRegister\Service\Registers\EntityEventPublisher::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\RegisterSchemaEventsInterface::class
			=> \OCA\OpenRegister\Service\Registers\EntityEventPublisher::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\SourceEventsInterface::class
			=> \OCA\OpenRegister\Service\Registers\EntityEventPublisher::class,
		\OCA\OpenRegister\Service\Registers\RegisterCacheHandlerInterface::class
			=> \OCA\OpenRegister\Service\Registers\RegisterCacheHandler::class,
	];
}//end class
