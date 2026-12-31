<?php

/**
 * Where a circuit breaker keeps its state, and whether every worker shares it.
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

use OCP\IMemcache;

/**
 * The breaker's state store: the memcache, or none, and whether it is shared by every worker.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class BreakerStore {
	/**
	 * Constructor.
	 *
	 * @param IMemcache|null $cache  The state store; null lets every call through.
	 * @param bool           $shared Whether the store is shared by every worker.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function __construct(
		public readonly ?IMemcache $cache,
		public readonly bool $shared,
	) {
	}//end __construct()
}//end class
