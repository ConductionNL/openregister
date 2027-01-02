<?php

/**
 * The response cache in front of facet computation, and what keeps it honest.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Keys, reads and writes the facet response cache.
 *
 * 🔴 THE KEY CARRIES THE CALLER AND THE FRESHNESS TOKEN, and both halves are
 * load-bearing. Without the caller, one person's facet buckets are served to
 * another and RBAC is bypassed by a cache hit. Without the freshness token
 * the only invalidation is the TTL, a schema change or an admin cache flush,
 * which is how a folder pane came to offer a category nobody had
 * (openregister#3560).
 *
 * Its own class so those two are decided in one place rather than beside the
 * computation they are meant to be safe for. A missing cache backend is not
 * an error here: every read answers null and every write is dropped, so the
 * facets are simply computed again.
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */
class FacetResponseCache {

	/**
	 * Cache TTL for facet responses (1 hour).
	 *
	 * This TTL is the CEILING on staleness, not the invalidation. A cached entry
	 * is unreachable as soon as an object write bumps the freshness token folded
	 * into its key (see FacetCacheVersion). It used to be the only invalidation
	 * besides a schema change and an admin cache flush, which is how a folder pane
	 * came to offer a category nobody had (openregister#3560).
	 *
	 * @var int
	 */
	private const FACET_CACHE_TTL = 3600;

	/**
	 * Cache TTL for collection-wide facets (1 hour).
	 *
	 * Collection-wide facets change even less frequently.
	 *
	 * @var int
	 */
	private const COLLECTION_FACET_TTL = 3600;

	/**
	 * Distributed cache for facet responses.
	 *
	 * Typed as `ICache`, which is what `ICacheFactory` actually returns and
	 * all this class asks of it (`get` and `set`). The property used to
	 * declare `IMemcache`, a promise the factory never made; only the two
	 * methods above are called, so nothing narrower is needed.
	 *
	 * @var ICache|null
	 */
	private ?ICache $facetCache = null;

	/**
	 * Whether the backend has been opened (or found unavailable) yet; it is opened once, on first use.
	 *
	 * @var boolean
	 */
	private bool $facetCacheOpened = false;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory     $cacheFactory      Builds the distributed, then the local, cache.
	 * @param IUserSession      $userSession       The caller, whose identity is part of the key.
	 * @param FacetCacheVersion $facetCacheVersion Per-scope freshness counter folded into the key.
	 * @param LoggerInterface   $logger            Hits, writes and an unavailable backend.
	 */
	public function __construct(
		private readonly ICacheFactory $cacheFactory,
		private readonly IUserSession $userSession,
		private readonly FacetCacheVersion $facetCacheVersion,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The facet cache backend, opened on first use: the distributed cache, else the local one, else none.
	 *
	 * @return ICache|null The backend, or null when no caching is available (logged once).
	 */
	private function backend(): ?ICache {
		if ($this->facetCacheOpened === false) {
			$this->facetCacheOpened = true;
			$this->facetCache       = $this->openBackend();
		}

		return $this->facetCache;
	}//end backend()

	/**
	 * Open the distributed cache, falling back to the local one; null (logged) when neither is available.
	 *
	 * @return ICache|null The opened backend.
	 */
	private function openBackend(): ?ICache {
		try {
			return $this->cacheFactory->createDistributed('openregister_facets');
		} catch (\Exception $e) {
			// Fallback to local cache if distributed cache unavailable.
			try {
				return $this->cacheFactory->createLocal('openregister_facets');
			} catch (\Exception $e) {
				// No caching available - cache operations are skipped.
				$this->logger->warning(
					message: '[FacetResponseCache] Facet caching unavailable',
					context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
				);
				return null;
			}
		}
	}//end openBackend()

	/**
	 * Generate cache key for facet responses.
	 *
	 * @param array $facetQuery Query for faceting (without pagination).
	 * @param array $facetConfig Facet configuration.
	 *
	 * @return string Cache key.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	public function keyFor(array $facetQuery, array $facetConfig): string {
		// Create RBAC-aware cache key: the user and organisation are part of it.
		$cacheData = [
			'facets' => $facetConfig,
			'filters' => array_diff_key($facetQuery, ['_facets' => true]),
			'user' => $this->currentUserId(),
			'org' => ($facetQuery['@self']['organisation'] ?? null),
			'version' => '2.0',
			// Increment to invalidate when RBAC logic changes.
			// **FRESHNESS**: an object write bumps the counter for its (register,
			// schema) scope, which changes this token, which changes the key. So a
			// facet computed before the write is unreachable after it, and the
			// bucket list beside a live `results` array can no longer be an hour
			// old (openregister#3560). Without this the only invalidation was the
			// TTL, a schema change, or an admin cache flush.
			'freshness' => $this->facetFreshnessToken(facetQuery: $facetQuery),
		];

		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only builds a cache, lock or settings key, not a security value.
		return 'facet_rbac_' . md5(json_encode($cacheData));
	}//end keyFor()

	/**
	 * The signed-in user's id, or `anonymous`, for role-based access control in the cache key.
	 *
	 * @return string The user id.
	 */
	private function currentUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'anonymous';
		}

		return $user->getUID();
	}//end currentUserId()

	/**
	 * Freshness token for the scopes this facet query reads from.
	 *
	 * The scope is taken from the query itself, which already carries numeric
	 * register and schema ids by the time faceting runs (the numeric-ID contract
	 * on ObjectService::searchObjects; ObjectsController resolves the slugs in the
	 * URL before building the query). Those are the same ids ObjectEntity stores,
	 * so the counter a write bumps is the counter this read consults. Deriving the
	 * scope from the query costs no database work, which matters because the whole
	 * point of the cache is to avoid the aggregation underneath it.
	 *
	 * @param array $facetQuery Query for faceting (without pagination).
	 *
	 * @psalm-param   array<string, mixed> $facetQuery
	 * @phpstan-param array<string, mixed> $facetQuery
	 *
	 * @return string Token that changes when any covered scope is written to.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-an-object-write-must-invalidate-the-facet-response-derived-from-it
	 */
	private function facetFreshnessToken(array $facetQuery): string {
		return $this->facetCacheVersion->tokenForScope(
			registers: $this->registerScope(facetQuery: $facetQuery),
			schemas: $this->schemaScope(facetQuery: $facetQuery)
		);
	}//end facetFreshnessToken()

	/**
	 * The register ids a facet query is scoped to, in every spelling it may use.
	 *
	 * @param array<string, mixed> $facetQuery The facet query.
	 *
	 * @return array<int, string>
	 */
	private function registerScope(array $facetQuery): array {
		return $this->scopeIdsFromQuery(
			values: [
				($facetQuery['@self']['registers'] ?? null),
				($facetQuery['@self']['register'] ?? null),
				($facetQuery['_registers'] ?? null),
			]
		);
	}//end registerScope()

	/**
	 * The schema ids a facet query is scoped to, in every spelling it may use.
	 *
	 * @param array<string, mixed> $facetQuery The facet query.
	 *
	 * @return array<int, string>
	 */
	private function schemaScope(array $facetQuery): array {
		return $this->scopeIdsFromQuery(
			values: [
				($facetQuery['@self']['schemas'] ?? null),
				($facetQuery['@self']['schema'] ?? null),
				($facetQuery['_schemas'] ?? null),
			]
		);
	}//end schemaScope()

	/**
	 * Flatten the register/schema positions of a query into a list of id strings.
	 *
	 * Each position may be absent, a scalar id, or a list of ids. Anything that is
	 * not a scalar is dropped rather than guessed: an unrecognised shape widens the
	 * scope to the global counter, which over-invalidates but never under-invalidates.
	 *
	 * @param array $values Candidate values from the query, most specific first.
	 *
	 * @psalm-param   array<int, mixed> $values
	 * @phpstan-param array<int, mixed> $values
	 *
	 * @return array<int, string> Distinct id strings, possibly empty.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-an-object-write-must-invalidate-the-facet-response-derived-from-it
	 */
	private function scopeIdsFromQuery(array $values): array {
		$ids = [];

		foreach ($values as $value) {
			foreach (self::candidatesOf(value: $value) as $candidate) {
				$id = self::scopeIdOf(candidate: $candidate);
				if ($id !== null) {
					$ids[] = $id;
				}
			}
		}

		return array_values(array_unique($ids));
	}//end scopeIdsFromQuery()

	/**
	 * The candidate ids of one query value: none for null, its items for a list, else itself.
	 *
	 * @param mixed $value The query value.
	 *
	 * @return array The candidates
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	private static function candidatesOf(mixed $value): array {
		if ($value === null) {
			return [];
		}

		if (is_array($value) === true) {
			return $value;
		}

		return [$value];
	}//end candidatesOf()

	/**
	 * A candidate as a scope id: a non-empty int or string, as a string.
	 *
	 * @param mixed $candidate The candidate.
	 *
	 * @return string|null The id
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	private static function scopeIdOf(mixed $candidate): ?string {
		if (is_int($candidate) === false && is_string($candidate) === false) {
			return null;
		}

		$id = (string)$candidate;
		if ($id === '') {
			return null;
		}

		return $id;
	}//end scopeIdOf()

	/**
	 * Get cached facet response.
	 *
	 * @param string $cacheKey Cache key to lookup.
	 *
	 * @return array|null Cached response or null if not found.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	public function get(string $cacheKey): ?array {
		$backend = $this->backend();
		if ($backend === null) {
			return null;
		}

		try {
			$cached = $backend->get($cacheKey);
			if ($cached !== null) {
				return $this->cacheHit(cacheKey: $cacheKey, cached: $cached);
			}
		} catch (\Exception $e) {
			// Cache get failed, continue without cache.
		}

		return null;
	}//end get()

	/**
	 * A cached facet response, logged and marked as a cache hit.
	 *
	 * @param string               $cacheKey The cache key.
	 * @param array<string, mixed> $cached   The cached facet response.
	 *
	 * @return array<string, mixed> The response with `performance_metadata.cache_hit` set.
	 */
	private function cacheHit(string $cacheKey, array $cached): array {
		$this->logger->debug(
			message: '[FacetResponseCache] Facet response cache hit',
			context: ['file' => __FILE__, 'line' => __LINE__, 'cacheKey' => $cacheKey]
		);
		// Add cache metadata.
		$cached['performance_metadata']['cache_hit'] = true;
		return $cached;
	}//end cacheHit()

	/**
	 * Cache facet response for future requests.
	 *
	 * @param string $cacheKey Cache key.
	 * @param array $result Facet result to cache.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	public function put(string $cacheKey, array $result): void {
		$backend = $this->backend();
		if ($backend === null) {
			return;
		}

		try {
			$backend->set($cacheKey, $result, $this->ttlFor(result: $result));
			$this->logCached(cacheKey: $cacheKey, result: $result);
		} catch (\Exception $e) {
			// Cache set failed, continue without caching.
		}//end try
	}//end put()

	/**
	 * How long a facet response is cached: shorter when it fell back to the collection strategy.
	 *
	 * @param array<string, mixed> $result The facet response.
	 *
	 * @return int The TTL in seconds.
	 */
	private function ttlFor(array $result): int {
		// Use different TTL based on strategy.
		$fallbackUsed = $result['performance_metadata']['fallback_used'] ?? false;
		$ttl = self::FACET_CACHE_TTL;
		if ($fallbackUsed === true) {
			$ttl = self::COLLECTION_FACET_TTL;
		}

		return $ttl;
	}//end ttlFor()

	/**
	 * Log a cached facet response with its TTL and strategy.
	 *
	 * @param string               $cacheKey The cache key.
	 * @param array<string, mixed> $result   The facet response.
	 *
	 * @return void
	 */
	private function logCached(string $cacheKey, array $result): void {
		$this->logger->debug(
			message: '[FacetResponseCache] Facet response cached',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'cacheKey' => $cacheKey,
				'ttl' => $this->ttlFor(result: $result),
				'strategy' => $result['performance_metadata']['strategy'] ?? 'unknown',
			]
		);
	}//end logCached()

}//end class
