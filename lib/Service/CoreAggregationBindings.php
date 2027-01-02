<?php

/**
 * Interface => service map of the aggregation services in the Core area.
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
 * The aggregation part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreAggregationBindings {

	/**
	 * The aggregation interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface::class
			=> \OCA\OpenRegister\Service\Aggregation\AggregationRunner::class,
		\OCA\OpenRegister\Service\Aggregation\WidgetAnnotationValidatorInterface::class
			=> \OCA\OpenRegister\Service\Aggregation\WidgetAnnotationValidator::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\AdhocAggregationInterface::class
			=> \OCA\OpenRegister\Service\Aggregation\AggregationRunner::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\NamedAggregationInterface::class
			=> \OCA\OpenRegister\Service\Aggregation\AggregationRunner::class,
	];
}//end class
