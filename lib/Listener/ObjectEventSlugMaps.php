<?php

/**
 * Per-request map of declared register and schema slugs to their ids.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;

/**
 * Resolves the slugs subscriptions declare to register and schema ids, once per request.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ObjectEventSlugMaps {

	/**
	 * Seconds a resolved slug-to-id map stays in the local cache.
	 *
	 * @var integer
	 */
	private const MAP_TTL = 60;

	/**
	 * Register ids matching a declared register token, keyed by lower-cased token.
	 *
	 * @var array<string, array<int, string>>|null
	 */
	private ?array $registerIds = null;

	/**
	 * Schema ids matching a declared schema token, keyed by lower-cased token.
	 *
	 * @var array<string, array<int, string>>|null
	 */
	private ?array $schemaIds = null;

	/**
	 * The lookup failure not yet reported, if any.
	 *
	 * @var \Throwable|null
	 */
	private ?\Throwable $failure = null;

	/**
	 * The trace the map build time is added to; set by the caller on each lookup.
	 *
	 * @var ObjectEventTrace|null
	 */
	private ?ObjectEventTrace $tracer = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The server container.
	 * @param ICacheFactory $cacheFactory Cache factory for the slug map.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ICacheFactory $cacheFactory,
	) {

	}//end __construct()

	/**
	 * Per-request map of declared slug to the ids it resolves to.
	 *
	 * Built ONCE per request for every slug declared by every app, and cached
	 * in the local (APCu) cache for {@see self::MAP_TTL} seconds on top of
	 * that. This is the load-bearing part of the mechanism: a per-dispatch slug
	 * lookup would be a database read per object write, which would cost more
	 * than the handlers it skips.
	 *
	 * Measured on the reference instance: neither the registers nor the
	 * schemas table carries an index on `slug`, so each lookup is a
	 * sequential scan — 1,137 us for the two of them, against ~29 us of
	 * steady-state per-dispatch filtering. Uncached, the fixed cost dominated
	 * the mechanism.
	 *
	 * The TTL is the price: a schema created in the last minute may not be
	 * matched yet, so a listener declaring its slug is invoked one cache
	 * generation late. Registers and schemas are configuration, written by
	 * import and admin action rather than by traffic, so a bounded minute of
	 * staleness is the right trade against a query on every object write.
	 *
	 * @param boolean          $isSchema True for schemas, false for registers.
	 * @param ObjectEventTrace $tracer   The trace the map build time is added to.
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function tokenMap(bool $isSchema, ObjectEventTrace $tracer): array {
		$this->tracer = $tracer;

		$known = $this->knownMap(isSchema: $isSchema);
		if ($known !== null) {
			return $known;
		}

		$run = $this->startRun(isSchema: $isSchema);
		$map = array_fill_keys(array_map('strtolower', $run->tokens), []);

		if ($run->tokens !== []) {
			$map = $this->resolveMap(run: $run, fallback: $map);
		}

		return $this->rememberMap(run: $run, map: $map);
	}//end tokenMap()

	/**
	 * Begin resolving one map: which map, when it started and the slugs it must cover.
	 *
	 * @param boolean $isSchema True for schemas, false for registers.
	 *
	 * @return ObjectEventSlugMapRun The resolution in progress.
	 */
	private function startRun(bool $isSchema): ObjectEventSlugMapRun {
		$run           = new ObjectEventSlugMapRun();
		$run->isSchema = $isSchema;
		$run->mapStart = (float)hrtime(true);
		$run->tokens   = $this->declaredTokens(isSchema: $isSchema);

		return $run;
	}//end startRun()

	/**
	 * The lookup failure not reported yet; reading it clears it.
	 *
	 * @return \Throwable|null The failure, or null when none happened since the last call.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function takeFailure(): ?\Throwable {
		$failure       = $this->failure;
		$this->failure = null;

		return $failure;
	}//end takeFailure()

	/**
	 * The map already resolved this request, if any.
	 *
	 * @param boolean $isSchema True for schemas, false for registers.
	 *
	 * @return array<string, array<int, string>>|null
	 */
	private function knownMap(bool $isSchema): ?array {
		if ($isSchema === true) {
			return $this->schemaIds;
		}

		return $this->registerIds;
	}//end knownMap()

	/**
	 * The slug tokens every app declared for registers or schemas.
	 *
	 * @param boolean $isSchema True for schemas, false for registers.
	 *
	 * @return array<int, string>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectEventSubscription is the request-wide subscription table every listener shares by design.
	 */
	private function declaredTokens(bool $isSchema): array {
		if ($isSchema === true) {
			return ObjectEventSubscription::declaredSchemaTokens();
		}

		return ObjectEventSubscription::declaredRegisterTokens();
	}//end declaredTokens()

	/**
	 * Answer a slug map from the local cache, else from the mapper.
	 *
	 * Sorts the run's tokens and sets its cache and cache key.
	 *
	 * @param ObjectEventSlugMapRun             $run      The resolution in progress.
	 * @param array<string, array<int, string>> $fallback The empty-but-built map kept when resolution fails.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function resolveMap(ObjectEventSlugMapRun $run, array $fallback): array {
		sort($run->tokens);

		$prefix = 'r:';
		if ($run->isSchema === true) {
			$prefix = 's:';
		}

		$run->cacheKey = $prefix . hash(algo: 'xxh128', data: implode(',', $run->tokens));
		$run->cache = $this->cacheFactory->createLocal('openregister_event_interest');
		$cached = $this->cachedMap(cache: $run->cache, cacheKey: $run->cacheKey);
		if ($cached !== null) {
			return $cached;
		}

		return ($this->fetchMap(run: $run) ?? $fallback);
	}//end resolveMap()

	/**
	 * A slug map from the local cache.
	 *
	 * @param ICache $cache    The local cache.
	 * @param string $cacheKey The map's key.
	 *
	 * @return array<string, array<int, string>>|null Null on a miss or an undecodable entry.
	 */
	private function cachedMap(ICache $cache, string $cacheKey): ?array {
		$cached = $cache->get($cacheKey);
		if (is_string($cached) === false) {
			return null;
		}

		$decoded = json_decode($cached, true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end cachedMap()

	/**
	 * A slug map from the register or schema mapper, stored in the local cache.
	 *
	 * A resolution failure must not swallow the listener: the caller keeps the
	 * map empty-but-built and every declaration falls through to the id
	 * comparison. Logged, never silent.
	 *
	 * @param ObjectEventSlugMapRun $run The resolution, with sorted tokens, cache and cache key set.
	 *
	 * @return array<string, array<int, string>>|null Null when the lookup failed.
	 */
	private function fetchMap(ObjectEventSlugMapRun $run): ?array {
		$mapperClass = RegisterMapperInterface::class;
		if ($run->isSchema === true) {
			$mapperClass = SchemaMapperInterface::class;
		}

		$map = null;
		try {
			$map = $this->container->get($mapperClass)->findIdsBySlugs($run->tokens);
			$run->cache->set($run->cacheKey, json_encode($map), self::MAP_TTL);
		} catch (\Throwable $e) {
			$this->failure = $e;
		}

		return $map;
	}//end fetchMap()

	/**
	 * Memoise a resolved token map for the rest of the request.
	 *
	 * @param ObjectEventSlugMapRun             $run The resolution: which map, and when it started.
	 * @param array<string, array<int, string>> $map The resolved map.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function rememberMap(ObjectEventSlugMapRun $run, array $map): array {
		if ($run->isSchema === true) {
			$this->schemaIds = $map;
		}

		if ($run->isSchema === false) {
			$this->registerIds = $map;
		}

		$this->tracer?->mapTime(start: $run->mapStart);

		return $map;
	}//end rememberMap()

}//end class
