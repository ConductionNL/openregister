<?php

/**
 * Where a circuit breaker reports: its log, and who it tells of each opening and closing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Resilience
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Resilience;

use Closure;
use Psr\Log\LoggerInterface;

/**
 * The breaker's logger and its optional transition listener.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class BreakerReporting {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger   The logger.
	 * @param Closure|null    $onChange Told of each opening and closing: (string $key, bool $open, int $coolDown): void.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function __construct(
		public readonly LoggerInterface $logger,
		public readonly ?Closure $onChange = null,
	) {
	}//end __construct()
}//end class
