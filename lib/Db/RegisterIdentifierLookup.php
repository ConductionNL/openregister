<?php

/**
 * The cross-request register lookup cache and the not-found diagnostics of RegisterMapper.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * How RegisterMapper answers one identifier lookup: the cached answer of a
 * filtered query, and the diagnostics of a lookup that every arm missed.
 *
 * Built once per mapper; the mapper keeps the organisation filter and the
 * request-scoped identity map, this class keeps the cache shared across
 * requests and the probe that tells "no such row" from "filtered away".
 *
 * @spec openspec/specs/register-slug-resolution/spec.md
 */
final class RegisterIdentifierLookup {

	/**
	 * What the lookup cache keeps for a query that found no register.
	 *
	 * @var string
	 */
	private const NO_REGISTER = 'none';

	/**
	 * Register lookups kept across requests, under the shared catalogue generation.
	 *
	 * @var MagicCatalogueCache|null
	 */
	private ?MagicCatalogueCache $lookups = null;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db         The connection the queries are built on.
	 * @param LoggerInterface    $logger     The logger of the miss diagnostics.
	 * @param ContainerInterface $container  The container the cache factory is read from.
	 * @param IAppConfig         $appConfig  The app configuration the cache reads.
	 * @param \Closure           $findEntity RegisterMapper::findEntity(), which maps one row to a Register.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly \Closure $findEntity,
	) {
	}//end __construct()

	/**
	 * Log the start of one uncached register lookup.
	 *
	 * @param RegisterLookup $lookup The identifier and filter flags.
	 *
	 * @return void
	 */
	public function logSearch(RegisterLookup $lookup): void {
		$this->logger->info(
			message: '[RegisterMapper] Searching for register',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $lookup->id,
				'rbac' => $lookup->rbac,
				'multi' => $lookup->multitenancy,
			]
		);
	}//end logSearch()

	/**
	 * The register a lookup query answers, kept across requests.
	 *
	 * The key is the query itself: its SQL and parameters, so the organisation
	 * filter the query carries is part of it and a caller only ever gets the
	 * answer their own query gives. A miss is kept too. Every register write
	 * starts a new generation (see bumpLookups()).
	 *
	 * @param IQueryBuilder $qb The lookup query, filters applied.
	 *
	 * @return Register|null The register, or null when there is none.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) queryKey() is a pure function of the query; there is nothing to inject.
	 */
	public function lookupRegister(IQueryBuilder $qb): ?Register {
		$key    = MagicCatalogueCache::queryKey(qb: $qb);
		$cached = $this->cache()->get(kind: 'register', table: $key);
		if ($cached === self::NO_REGISTER) {
			return null;
		}

		if (is_string($cached) === true) {
			$register = self::unserializedRegister(stored: $cached);
			if ($register !== null) {
				return $register;
			}
		}

		$register = $this->findEntityOrNull(qb: $qb);
		$this->rememberLookup(key: $key, register: $register);

		return $register;
	}//end lookupRegister()

	/**
	 * The one register the query selects, or null when it selects none.
	 *
	 * @param IQueryBuilder $qb The lookup query.
	 *
	 * @return Register|null The register, or null.
	 */
	private function findEntityOrNull(IQueryBuilder $qb): ?Register {
		try {
			return ($this->findEntity)(query: $qb);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end findEntityOrNull()

	/**
	 * Remember a lookup's outcome across requests: the serialised register, or the miss marker.
	 *
	 * @param string        $key      The lookup's query key.
	 * @param Register|null $register The register found, or null for a miss.
	 *
	 * @return void
	 */
	private function rememberLookup(string $key, ?Register $register): void {
		$stored = self::NO_REGISTER;
		if ($register !== null) {
			$stored = serialize($register);
		}

		$this->cache()->set(kind: 'register', table: $key, value: $stored);
	}//end rememberLookup()

	/**
	 * A register entity read back from the cache, or null when it is not one.
	 *
	 * @param string $stored The serialized entity.
	 *
	 * @return Register|null
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private static function unserializedRegister(string $stored): ?Register {
		try {
			$register = unserialize($stored, ['allowed_classes' => [Register::class, \DateTime::class, \DateTimeImmutable::class]]);
		} catch (\Throwable $e) {
			return null;
		}

		if ($register instanceof Register === false) {
			return null;
		}

		return $register;
	}//end unserializedRegister()

	/**
	 * The cross-request lookup cache, built on first use.
	 *
	 * @return MagicCatalogueCache The cache; a disabled one without a cache factory.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) fromContainer() is the named constructor of the cache.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function cache(): MagicCatalogueCache {
		if ($this->lookups === null) {
			$this->lookups = MagicCatalogueCache::fromContainer(container: $this->container, appConfig: $this->appConfig);
		}

		return $this->lookups;
	}//end cache()

	/**
	 * Log a register lookup that every arm missed, and rethrow the miss.
	 *
	 * The probe runs only here, on a miss: a hit needs no diagnostics, and asking
	 * it on every lookup doubled the queries of each uncached register read.
	 *
	 * The probe asks the same arms the lookup asked: both come from IdentifierArms::of().
	 *
	 * @param RegisterLookup                                  $lookup The identifier and filter flags.
	 * @param \OCP\AppFramework\Db\DoesNotExistException|null $e      The last arm's miss.
	 *
	 * @return never
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException Always.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-schema-and-register-resolution-is-read-once-per-request
	 */
	public function reportMiss(RegisterLookup $lookup, ?\OCP\AppFramework\Db\DoesNotExistException $e): never {
		$e ??= new DoesNotExistException('Register not found: ' . $lookup->id);
		$existsBeforeFilter = $this->probeRegisterBeforeFilters(id: $lookup->id, arms: IdentifierArms::of(id: $lookup->id));
		$context = self::missContext(lookup: $lookup, existsBeforeFilter: $existsBeforeFilter) + ['error' => $e->getMessage()];

		// `existsBeforeFilter` separates "no such row" from "the row matched
		// and then a filter removed it": a bad identifier versus a scoping bug.
		// Only the scoping bug is an error. A register that does not exist is an
		// ordinary miss: callers such as ExternalIntegrationRouter probe several
		// spellings of a register slug and catch this exception, and the probe
		// above has already logged the absence at warning level, so this line is
		// debug to avoid reporting the same miss twice.
		if ($existsBeforeFilter === false) {
			$this->logger->debug(message: '[RegisterMapper] Register does not exist', context: $context);
			throw $e;
		}

		$this->logger->error(message: '[RegisterMapper] Register not found after filters', context: $context);
		throw $e;
	}//end reportMiss()

	/**
	 * The log context of a register lookup that every arm missed, without the error.
	 *
	 * @param RegisterLookup $lookup             The identifier and filter flags.
	 * @param bool           $existsBeforeFilter Whether a row matched before the filters.
	 *
	 * @return array<string, mixed> The context, in log order.
	 */
	private static function missContext(RegisterLookup $lookup, bool $existsBeforeFilter): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'identifier' => $lookup->id,
			'existsBeforeFilter' => $existsBeforeFilter,
			'multiEnabled' => $lookup->multitenancy,
			'rbacEnabled' => $lookup->rbac,
		];
	}//end missContext()

	/**
	 * A query for the register one arm of an identifier matches.
	 *
	 * @param int|string $id  The identifier.
	 * @param string     $arm The column to match, one of the IdentifierArms constants.
	 *
	 * @return IQueryBuilder The query, without filters.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-schema-and-register-resolution-is-read-once-per-request
	 */
	public function identifierQuery(string|int $id, string $arm): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_registers')
			->where(IdentifierArms::condition(qb: $qb, arm: $arm, id: $id));

		return $qb;
	}//end identifierQuery()

	/**
	 * Whether the register exists before the organisation filter, for the
	 * not-found diagnostics. Each arm's probe is capped to one row in id order,
	 * so duplicate slugs cannot raise MultipleObjectsReturnedException out of it.
	 *
	 * @param int|string         $id   The identifier.
	 * @param array<int, string> $arms The arms the lookup asked, in order.
	 *
	 * @return bool Whether a row matched.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	private function probeRegisterBeforeFilters(string|int $id, array $arms): bool {
		$cause = \OCP\AppFramework\Db\DoesNotExistException::class;
		foreach ($arms as $arm) {
			try {
				$testResult = ($this->findEntity)(query: $this->buildProbeQuery(id: $id, arm: $arm));
			} catch (\OCP\AppFramework\Db\DoesNotExistException|\OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
				$cause = $e::class;
				continue;
			}

			$this->logProbeHit(id: $id, register: $testResult);
			return true;
		}

		$this->logProbeMiss(id: $id, cause: $cause);
		return false;
	}//end probeRegisterBeforeFilters()

	/**
	 * The unfiltered probe query for one arm, capped to the oldest row so
	 * duplicate slugs cannot raise MultipleObjectsReturnedException.
	 *
	 * @param int|string $id  The identifier.
	 * @param string     $arm The column to match, one of the IdentifierArms constants.
	 *
	 * @return IQueryBuilder The query, without filters.
	 */
	private function buildProbeQuery(string|int $id, string $arm): IQueryBuilder {
		$qb = $this->identifierQuery(id: $id, arm: $arm);
		$qb->orderBy('id', 'ASC');
		$qb->setMaxResults(1);

		return $qb;
	}//end buildProbeQuery()

	/**
	 * Log that the probe found the register before the filters.
	 *
	 * @param int|string $id       The identifier.
	 * @param Register   $register The row the probe found.
	 *
	 * @return void
	 */
	private function logProbeHit(string|int $id, Register $register): void {
		$this->logger->debug(
			message: '[RegisterMapper] Register exists before filters',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $id,
				'registerId' => $register->getId(),
				'organisation' => $register->getOrganisation(),
			]
		);
	}//end logProbeHit()

	/**
	 * Log that no arm found the register before the filters.
	 *
	 * The exception class is recorded in `cause` rather than hedged in prose:
	 * absence and duplication have different fixes (learniq#620).
	 *
	 * @param int|string $id    The identifier.
	 * @param string     $cause The class of the last arm's exception.
	 *
	 * @return void
	 */
	private function logProbeMiss(string|int $id, string $cause): void {
		$this->logger->warning(
			message: '[RegisterMapper] Register not resolvable before filters',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'identifier' => $id,
				'cause' => $cause,
			]
		);
	}//end logProbeMiss()

	/**
	 * The schema-to-registers map, from the cross-request cache or one read of every register.
	 *
	 * @return array<string, list<int>>
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function registersBySchema(): array {
		$cached = $this->identifierLookup()->cache()->get(kind: 'registers-by-schema', table: 'all');
		if (is_array($cached) === true) {
			return $cached;
		}

		$bySchema = $this->readRegistersBySchema();
		$this->identifierLookup()->cache()->set(kind: 'registers-by-schema', table: 'all', value: $bySchema);

		return $bySchema;
	}//end registersBySchema()

	/**
	 * Read every register once and map each schema id it lists to the register ids, ascending.
	 *
	 * @return array<string, list<int>>
	 */
	private function readRegistersBySchema(): array {
		// Three platforms in production: SQLite (no REGEXP function),
		// MariaDB / MySQL (has REGEXP), and Postgres (has SIMILAR TO
		// but stores the `schemas` column as `json`, which doesn't
		// even cast cleanly to text for a LIKE prefilter without an
		// explicit `::text` cast). The intersection of "portable" and
		// "works regardless of `schemas` column type" is "fetch every
		// register row and decode in PHP".
		//
		// Registers are O(10s) per install, so the cost is trivial.
		// The previous MySQL-only REGEXP query (with `[[:<:]]N[[:>:]]`
		// word-boundary syntax) is replaced wholesale — see #50.
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'schemas')
			->from('openregister_registers');

		// NC's IResult (OC\DB\ResultAdapter) does not expose Doctrine's
		// fetchAllAssociative() on every supported server (absent on NC 32) —
		// calling it throws "undefined method". This method runs inside the
		// PermissionHandlerInterface authorization resolver (getRegisterForSchema), whose
		// catch re-throws as AuthorizationUnresolvableException and FAIL-CLOSES
		// the action — so on NC 32 EVERY RBAC-checked read (find(): dashboard
		// widgets, status-transition engine, single-object reads) is denied,
		// even for admin. Iterate fetch() instead, matching MarkerLookupTrait.
		return self::registerIdsBySchema(rows: $this->rows(qb: $qb));
	}//end readRegistersBySchema()

	/**
	 * Index register rows by the schema ids they list: schema id => sorted, unique register ids.
	 *
	 * @param array<int, array<string, mixed>> $rows Register rows with `id` and `schemas`.
	 *
	 * @return array<string, int[]> The index.
	 */
	private static function registerIdsBySchema(array $rows): array {
		$bySchema = [];
		foreach ($rows as $row) {
			$schemas = (new RegisterMapperHelper())->decodeSchemasField(raw: ($row['schemas'] ?? null));
			foreach (array_unique(array_map('strval', $schemas)) as $candidate) {
				$bySchema[$candidate][] = (int)$row['id'];
			}
		}

		foreach ($bySchema as $schema => $ids) {
			sort($ids);
			$bySchema[$schema] = $ids;
		}

		return $bySchema;
	}//end registerIdsBySchema()

	/**
	 * Run a query and read every row with fetch(), closing the cursor.
	 *
	 * NC's IResult (OC\DB\ResultAdapter) does not expose Doctrine's fetchAllAssociative()
	 * on every supported server (absent on NC 32), so rows are read one by one.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	public function rows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows   = [];
		while (($row = $result->fetch()) !== false) {
			$rows[] = $row;
		}

		$result->closeCursor();

		return $rows;
	}//end rows()
}//end class
