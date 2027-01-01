<?php

/**
 * The cross-request register lookup cache of RegisterMapper.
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

/**
 * How RegisterMapper keeps register answers across requests: the cached answer
 * of a filtered identifier query, and the schema-to-registers index.
 *
 * Built once per mapper; the mapper keeps the organisation filter and the
 * request-scoped identity map, this class keeps the cache shared across
 * requests. The diagnostics of a miss live in RegisterMissDiagnostics.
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
	 * @param \Closure $newCache   Builds the cross-request cache, on first use.
	 * @param \Closure $findEntity RegisterMapper::findEntity(), which maps one row to a Register.
	 *
	 * @phpstan-param \Closure(IQueryBuilder $query): Register $findEntity
	 *
	 * @return void
	 */
	public function __construct(
		private readonly \Closure $newCache,
		private readonly \Closure $findEntity,
	) {
	}//end __construct()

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

		$register = self::cachedRegister(cached: $cached);
		if ($register !== null) {
			return $register;
		}

		$register = $this->findEntityOrNull(qb: $qb);
		$this->rememberLookup(key: $key, register: $register);

		return $register;
	}//end lookupRegister()

	/**
	 * The register a cache entry holds, or null on a miss or an entry that no longer reads.
	 *
	 * @param mixed $cached What the cache returned.
	 *
	 * @return Register|null The register.
	 */
	private static function cachedRegister(mixed $cached): ?Register {
		if (is_string($cached) === false) {
			return null;
		}

		return self::unserializedRegister(stored: $cached);
	}//end cachedRegister()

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
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function cache(): MagicCatalogueCache {
		$this->lookups ??= ($this->newCache)();

		return $this->lookups;
	}//end cache()

	/**
	 * The schema-to-registers map, from the cross-request cache or one read of every register.
	 *
	 * @param IQueryBuilder $qb A fresh query builder; the read of every register is built on it.
	 *
	 * @return array<string, list<int>>
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function registersBySchema(IQueryBuilder $qb): array {
		$cached = $this->cache()->get(kind: 'registers-by-schema', table: 'all');
		if (is_array($cached) === true) {
			return $cached;
		}

		$bySchema = $this->readRegistersBySchema(qb: $qb);
		$this->cache()->set(kind: 'registers-by-schema', table: 'all', value: $bySchema);

		return $bySchema;
	}//end registersBySchema()

	/**
	 * Read every register once and map each schema id it lists to the register ids, ascending.
	 *
	 * @param IQueryBuilder $qb A fresh query builder.
	 *
	 * @return array<string, list<int>>
	 */
	private function readRegistersBySchema(IQueryBuilder $qb): array {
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

	/**
	 * The identifier match: uuid or slug case-insensitively, and the numeric id for a numeric identifier.
	 *
	 * @param IQueryBuilder $qb         The query the parameters are bound to.
	 * @param string        $identifier The identifier.
	 *
	 * @return \OCP\DB\QueryBuilder\ICompositeExpression The OR of the matches.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function identifierConditions(IQueryBuilder $qb, string $identifier): \OCP\DB\QueryBuilder\ICompositeExpression {
		$lower = strtolower($identifier);
		$conditions = $qb->expr()->orX(
			$qb->expr()->eq($qb->func()->lower('uuid'), $qb->createNamedParameter(value: $lower, type: IQueryBuilder::PARAM_STR)),
			$qb->expr()->eq($qb->func()->lower('slug'), $qb->createNamedParameter(value: $lower, type: IQueryBuilder::PARAM_STR))
		);
		if (is_numeric($identifier) === true) {
			$conditions->add(
				$qb->expr()->eq('id', $qb->createNamedParameter(value: (int)$identifier, type: IQueryBuilder::PARAM_INT))
			);
		}

		return $conditions;
	}//end identifierConditions()
}//end class
