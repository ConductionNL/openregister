<?php

/**
 * MagicCatalogueCache: what information_schema says about the magic tables,
 * kept across requests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude performance cache over information_schema; every answer is the one the catalogue query gives
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IMemcache;
use Psr\Container\ContainerInterface;

/**
 * Catalogue answers (a table exists, its column names and types, its decimal
 * sizes, its columns were verified against the schema) shared across requests.
 *
 * The per-process statics in MagicMapper reset on every web request, so each
 * request asked information_schema again: two to four catalogue queries per
 * request, the most expensive statements of a list, read or create.
 *
 * Entries live in the local cache (APCu) under a generation. The generation
 * lives in the distributed cache, so every node sees a new one at once.
 * Anything OpenRegister does to a magic table's structure (create, alter,
 * sync, drop) calls bump(), which makes every entry unreachable. bump() runs
 * again when the request ends, because on PostgreSQL the DDL may still sit in
 * an open transaction and a concurrent request could cache the old structure
 * under the new generation until it commits. The app version is part of the
 * key, so the migrations of an upgrade start from an empty cache. TTL bounds
 * whatever a change outside OpenRegister leaves behind, matching the
 * MagicMapper::TABLE_CACHE_TIMEOUT the process caches already use.
 *
 * The register and schema mappers keep their lookup answers here too, keyed
 * by the lookup query itself (see queryKey()); a register or schema write
 * calls bump() the same way.
 *
 * Without a local and a distributed cache every call is a miss and nothing is
 * stored, which is exactly the behaviour before this cache existed.
 */
final class MagicCatalogueCache {

	/**
	 * How long an entry is trusted, in seconds.
	 *
	 * @var int
	 */
	public const TTL = 300;

	/**
	 * The distributed-cache key that holds the generation.
	 *
	 * @var string
	 */
	private const GENERATION_KEY = 'generation';

	/**
	 * The generation this process read, or null before the first read.
	 *
	 * @var string|null
	 */
	private static ?string $generation = null;

	/**
	 * Whether a bump must run again when the request ends.
	 *
	 * @var bool
	 */
	private static bool $bumpPending = false;

	/**
	 * Whether the end-of-request bump is registered for this process.
	 *
	 * @var bool
	 */
	private static bool $shutdownRegistered = false;

	/**
	 * Set when a new generation could not be stored: the old one may still be
	 * readable, so this process reads nothing from the cache any more.
	 *
	 * @var bool
	 */
	private static bool $unusable = false;

	/**
	 * Constructor.
	 *
	 * @param ICache|null $local   The local cache the entries live in, null for none.
	 * @param ICache|null $shared  The distributed cache the generation lives in, null for none.
	 * @param string      $version The installed app version.
	 * @param bool        $enabled False when the instance lacks a real local or distributed cache.
	 */
	public function __construct(
		private readonly ?ICache $local,
		private readonly ?ICache $shared,
		private readonly string $version='',
		private readonly bool $enabled=true,
	) {
	}//end __construct()

	/**
	 * Build the cache from Nextcloud's cache factory.
	 *
	 * @param ICacheFactory $factory The cache factory.
	 * @param string        $version The installed app version.
	 *
	 * @return self The cache; a disabled one when either cache is missing.
	 */
	public static function fromFactory(ICacheFactory $factory, string $version): self {
		// The caches are always handed over (Nextcloud gives a null cache when
		// none is configured); without a real local and distributed cache the
		// catalogue cache stays switched off, so nothing is kept per node only.
		return new self(
			local: $factory->createLocal('openregister_catalogue'),
			shared: $factory->createDistributed('openregister_catalogue'),
			version: $version,
			enabled: ($factory->isLocalCacheAvailable() === true && $factory->isAvailable() === true)
		);
	}//end fromFactory()

	/**
	 * Build the cache from the server container; a disabled cache when it has no cache factory.
	 *
	 * @param ContainerInterface $container The server container.
	 * @param IAppConfig         $appConfig The app config, for the installed version.
	 *
	 * @return self The cache.
	 */
	public static function fromContainer(ContainerInterface $container, IAppConfig $appConfig): self {
		try {
			$factory = $container->get(ICacheFactory::class);
			if ($factory instanceof ICacheFactory === true) {
				$version = $appConfig->getValueString('openregister', 'installed_version', '');
				return self::fromFactory(factory: $factory, version: $version);
			}
		} catch (\Throwable $e) {
			// No cache: every lookup goes to the database, as it did before.
			return new self(local: null, shared: null);
		}

		return new self(local: null, shared: null);
	}//end fromContainer()

	/**
	 * The key of a query's answer: a hash of its SQL, parameters and parameter types.
	 *
	 * Everything that decides the answer (filters included) is in the query, so
	 * two callers share an entry only when they would run the very same query.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return string The key.
	 */
	public static function queryKey(IQueryBuilder $qb): string {
		return hash(
			algo: 'xxh128',
			data: $qb->getSQL()."\n".json_encode($qb->getParameters())."\n".json_encode($qb->getParameterTypes())
		);
	}//end queryKey()

	/**
	 * Whether entries are kept at all.
	 *
	 * @return bool True when caching is switched on and both caches are present.
	 */
	public function isEnabled(): bool {
		return $this->enabled === true && $this->local !== null && $this->shared !== null;
	}//end isEnabled()

	/**
	 * Read one entry.
	 *
	 * @param string $kind  What the entry holds (exists, columns, sizes, verified).
	 * @param string $table The table (or register+schema key) it is about.
	 *
	 * @return mixed The stored value, or null on a miss.
	 */
	public function get(string $kind, string $table): mixed {
		$key = $this->key(kind: $kind, table: $table);
		if ($key === null) {
			return null;
		}

		try {
			return $this->local?->get($key);
		} catch (\Throwable $e) {
			return null;
		}
	}//end get()

	/**
	 * Store one entry.
	 *
	 * @param string $kind  What the entry holds.
	 * @param string $table The table (or register+schema key) it is about.
	 * @param mixed  $value The value; null is never stored, it reads as a miss.
	 *
	 * @return void
	 */
	public function set(string $kind, string $table, mixed $value): void {
		$key = $this->key(kind: $kind, table: $table);
		if ($key === null || $value === null) {
			return;
		}

		try {
			$this->local?->set($key, $value, self::TTL);
		} catch (\Throwable $e) {
			// A cache that cannot be written only costs a catalogue query later.
			return;
		}
	}//end set()

	/**
	 * Make every entry unreachable, now and once more when the request ends.
	 *
	 * @return void
	 */
	public function bump(): void {
		if ($this->isEnabled() === false) {
			return;
		}

		$this->writeGeneration();
		self::$bumpPending = true;
		if (self::$shutdownRegistered === false) {
			self::$shutdownRegistered = true;
			register_shutdown_function([$this, 'flushPendingBump']);
		}
	}//end bump()

	/**
	 * Run the end-of-request bump, if a bump happened in this request.
	 *
	 * @return void
	 */
	public function flushPendingBump(): void {
		if (self::$bumpPending === false) {
			return;
		}

		self::$bumpPending = false;
		$this->writeGeneration();
	}//end flushPendingBump()

	/**
	 * Forget this process's generation and pending bump (tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$generation = null;
		self::$bumpPending = false;
		self::$unusable = false;
	}//end reset()

	/**
	 * The cache key of one entry, or null when caching is off.
	 *
	 * @param string $kind  What the entry holds.
	 * @param string $table The table it is about.
	 *
	 * @return string|null The key.
	 */
	private function key(string $kind, string $table): ?string {
		$generation = $this->generation();
		if ($generation === null) {
			return null;
		}

		return $this->version.'/'.$generation.'/'.$kind.'/'.$table;
	}//end key()

	/**
	 * The current generation, read once per process; a missing one is created.
	 *
	 * @return string|null The generation, or null when caching is off.
	 */
	private function generation(): ?string {
		if ($this->isUsable() === false) {
			return null;
		}

		if (self::$generation !== null) {
			return self::$generation;
		}

		$generation = $this->readOrCreateGeneration();
		if ($generation === null) {
			return null;
		}

		self::$generation = $generation;
		return $generation;
	}//end generation()

	/**
	 * Whether caching is on and the shared cache has not been found unusable.
	 *
	 * @return bool True when the cache may be asked.
	 */
	private function isUsable(): bool {
		return $this->isEnabled() === true && self::$unusable !== true;
	}//end isUsable()

	/**
	 * Reads the shared generation, storing a first one when none is there yet.
	 *
	 * @return string|null The generation, or null when the shared cache has none to give.
	 */
	private function readOrCreateGeneration(): ?string {
		try {
			$generation = $this->shared?->get(self::GENERATION_KEY);
			if (self::isGeneration(value: $generation) === false) {
				$this->storeFirstGeneration();
				$generation = $this->shared?->get(self::GENERATION_KEY);
			}
		} catch (\Throwable $e) {
			return null;
		}

		if (self::isGeneration(value: $generation) === false) {
			return null;
		}

		return $generation;
	}//end readOrCreateGeneration()

	/**
	 * Whether a cached value is a usable generation (a non-empty string).
	 *
	 * @param mixed $value The cached value.
	 *
	 * @return bool True for a non-empty string.
	 */
	private static function isGeneration(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isGeneration()

	/**
	 * Store a generation where none is stored yet.
	 *
	 * IMemcache::add() keeps a generation another request wrote first; a plain
	 * cache can only overwrite, which at worst drops entries once.
	 *
	 * @return void
	 */
	private function storeFirstGeneration(): void {
		if ($this->shared instanceof IMemcache) {
			$this->shared->add(self::GENERATION_KEY, $this->newGeneration());
			return;
		}

		$this->shared?->set(self::GENERATION_KEY, $this->newGeneration());
	}//end storeFirstGeneration()

	/**
	 * Store a fresh generation and use it in this process.
	 *
	 * @return void
	 */
	private function writeGeneration(): void {
		$generation = $this->newGeneration();
		try {
			$this->shared?->set(self::GENERATION_KEY, $generation);
			self::$generation = $generation;
		} catch (\Throwable $e) {
			self::$generation = null;
			self::$unusable = true;
		}
	}//end writeGeneration()

	/**
	 * A random generation value.
	 *
	 * @return string The value.
	 */
	private function newGeneration(): string {
		return bin2hex(random_bytes(6));
	}//end newGeneration()
}//end class
