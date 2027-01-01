<?php

/**
 * Finds the state store a circuit breaker keeps its counts in.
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

use OCP\ICacheFactory;
use OCP\IMemcache;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Picks the breaker state store: the distributed memcache, else a local one, else none.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class BreakerCacheResolver {
	/**
	 * Constructor.
	 *
	 * @param ICacheFactory   $cacheFactory The cache factory.
	 * @param LoggerInterface $logger       Told when no cache can be made, so every call passes.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function __construct(
		private readonly ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The breaker state store: the distributed memcache, else a local one, else none.
	 *
	 * @return BreakerStore The store (no cache lets calls through) and whether it is shared.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function store(): BreakerStore {
		try {
			$found = ($this->distributedStore() ?? $this->localStore());
			if ($found !== null) {
				return $found;
			}
		} catch (Throwable $e) {
			$this->logger->warning('[BreakerRegistry] no breaker cache, every call passes: ' . $e->getMessage());
		}

		return new BreakerStore(cache: null, shared: false);
	}//end store()

	/**
	 * The shared store over the distributed memcache, or null when there is none.
	 *
	 * @return BreakerStore|null The store.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	private function distributedStore(): ?BreakerStore {
		if ($this->cacheFactory->isAvailable() !== true) {
			return null;
		}

		$distributed = $this->cacheFactory->createDistributed('openregister_breakers');
		if ($distributed instanceof IMemcache) {
			return new BreakerStore(cache: $distributed, shared: true);
		}

		return null;
	}//end distributedStore()

	/**
	 * The instance-local store over the local memcache, or null when there is none.
	 *
	 * @return BreakerStore|null The store.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	private function localStore(): ?BreakerStore {
		$local = $this->cacheFactory->createLocal('openregister_breakers');
		if ($local instanceof IMemcache) {
			return new BreakerStore(cache: $local, shared: false);
		}

		return null;
	}//end localStore()
}//end class
