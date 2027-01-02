<?php

/**
 * Interface => service map of the database services in the Core area.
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
 * The database part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreDbalBindings {

	/**
	 * The database interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionServiceInterface::class
			=> \OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService::class,
		\OCA\OpenRegister\Service\Dbal\DbalConnectionFactoryInterface::class
			=> \OCA\OpenRegister\Service\Dbal\DbalConnectionFactory::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface::class
			=> \OCA\OpenRegister\Service\Dbal\DbalConnectionFactory::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface::class
			=> \OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface::class
			=> \OCA\OpenRegister\Service\Dbal\QueryPreviewService::class,
	];
}//end class
