<?php

/**
 * Declared register and schema slugs, resolved to ids.
 *
 * Split out of ObjectEventProxyListener, which routes each dispatched event
 * to the subscriptions that want it; this answers the slug-to-id map from the local cache or the mapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
use Psr\Log\LoggerInterface;

/**
 * Resolves the slug tokens apps declared on object-event subscriptions to ids.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ObjectEventSlugLookup {

	/**
	 * Seconds a resolved slug-to-id map stays in the local cache.
	 *
	 * @var integer
	 */
	public const MAP_TTL = 60;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container    The server container, for the register and schema mappers.
	 * @param ICacheFactory      $cacheFactory Cache factory for the slug map.
	 * @param LoggerInterface    $logger       Where a failed resolution is reported.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The slug tokens every app declared for registers or schemas.
	 *
	 * @param boolean $isSchema True for schemas, false for registers.
	 *
	 * @return array<int, string>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectEventSubscription is the request-wide subscription table every listener shares by design.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function declaredTokens(bool $isSchema): array {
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
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function resolveMap(ObjectEventSlugMapRun $run, array $fallback): array {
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
			$this->logger->warning('Filtered object-event subscription could not resolve slugs: ' . $e->getMessage(), ['exception' => $e]);
		}

		return $map;
	}//end fetchMap()
}//end class
