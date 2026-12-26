<?php

/**
 * ObjectsSchemaTarget — the schemas a unified-search query reaches.
 *
 * Resolves the schema, register and chunk target of an objects search: an explicit schema filter
 * or the searchable allow-list, narrowed by scopes, by the provider identity the query came in
 * under and by the per-object index, and limited to a register's schemas for the file arm.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\SearchSchemaNarrowingInterface;
use OCP\Search\ISearchQuery;

/**
 * The schema target of an objects search.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
final class ObjectsSchemaTarget {
	/**
	 * Schemas per chunk of the searchable allow-list.
	 */
	private const SCHEMA_CHUNK_SIZE = 50;


	/**
	 * The file arm; null keeps the older widening, where a file match answers its owning object.
	 *
	 * @var FileHitSearch|null
	 */
	private readonly ?FileHitSearch $fileHits;

	/**
	 * The per-object index that names the schemas a term can hit; null opens every searchable schema.
	 *
	 * @var SearchSchemaNarrowingInterface|null
	 */
	private readonly ?SearchSchemaNarrowingInterface $indexNarrowing;

	/**
	 * The searchable and opted-out schema ids.
	 *
	 * @var SearchableSchemaIds
	 */
	private readonly SearchableSchemaIds $schemaIds;

	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog      The schema catalog.
	 * @param ObjectsProviderOutput          $output       The provider's logger and l10n.
	 * @param SearchScopeCatalog             $scopeCatalog The searchable schemas described the way a scope names them.
	 * @param SearchProviderIdentities       $identities   The identities the provider presents itself under.
	 * @param ObjectsProviderArms|null       $arms         The file arm and index narrowing, when wired.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function __construct(
		RegisterSchemaCatalogInterface $catalog,
		ObjectsProviderOutput $output,
		private readonly SearchScopeCatalog $scopeCatalog,
		private readonly SearchProviderIdentities $identities,
		?ObjectsProviderArms $arms=null,
	) {
		$this->fileHits       = $arms?->fileHits;
		$this->indexNarrowing = $arms?->indexNarrowing;
		$this->schemaIds      = new SearchableSchemaIds(catalog: $catalog, output: $output);
	}//end __construct()

	/**
	 * The schema chunks a search fans out over, and the explicit schema filter.
	 *
	 * An explicit schema filter gives a single null chunk ("the schema already in
	 * the query"); a reference that resolves to nothing travels as written, so the
	 * one refusal lives in ObjectService. Without it the search is bounded to the
	 * searchable-schema allow-list, chunked by SCHEMA_CHUNK_SIZE, because an
	 * unconstrained union over every schema table exhausts the database lock table
	 * on a many-schema instance. Null means the answer is an empty result: the
	 * filter names an opted-out schema, nothing is searchable, or the scopes
	 * narrow to nothing.
	 *
	 * @param ISearchQuery $query The search query from Nextcloud
	 *
	 * @return array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool}|null
	 *         The chunks and schema filter, the schema ids the file arm searches, the register filter (an id as int),
	 *         and whether only file hits were asked for; null when nothing is searchable.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchScopes::parse is the named constructor of a value object
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function resolve(ISearchQuery $query): ?array {
		/*
		 * @var string|null $schema
		 */

		$schema = $query->getFilter('schema')?->get();

		// Read before the schema list is built, because it is what narrows that list.
		$scopes = SearchScopes::parse(raw: $query->getFilter('scopes')?->get());

		if (empty($schema) === false) {
			return $this->explicitSchemaTarget(query: $query, scopes: $scopes);
		}

		return $this->searchableSchemasTarget(query: $query, scopes: $scopes);
	}//end resolve()

	/**
	 * The target of a search that names its schema: one null chunk, or null when that schema is opted out.
	 *
	 * @param ISearchQuery $query  The search query, for its schema and provider filters.
	 * @param SearchScopes $scopes The parsed scopes.
	 *
	 * @return array|null The target.
	 *
	 * @psalm-return array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool}|null
	 */
	private function explicitSchemaTarget(ISearchQuery $query, SearchScopes $scopes): ?array {
		$schema = $query->getFilter('schema')?->get();

		// The opt-out list is numeric, so a slug is resolved before the comparison.
		$schemaId = $this->schemaIds->schemaIdOf(reference: $schema);
		if ($this->explicitSchemaSearched(query: $query, schemaId: $schemaId) === false) {
			return null;
		}

		$schemaIds = [];
		if ($schemaId !== null) {
			$schemaIds = [$schemaId];
		}

		return $this->target(
			arm: ['chunks' => [null], 'schema' => ($schemaId ?? $schema), 'schemaIds' => $schemaIds, 'filesOnly' => $scopes->filesOnly],
			query: $query
		);
	}//end explicitSchemaTarget()

	/**
	 * Whether a schema a search names is searched: not opted out, and kept by the provider identity.
	 *
	 * @param ISearchQuery $query    The search query, for its provider filter.
	 * @param int|null     $schemaId The named schema's id, null when it resolves to none.
	 *
	 * @return bool True when the schema is searched.
	 */
	private function explicitSchemaSearched(ISearchQuery $query, ?int $schemaId): bool {
		if ($schemaId !== null && in_array($schemaId, $this->schemaIds->getNonSearchableIds(), true) === true) {
			return false;
		}

		return $this->identityKeepsSchema(identity: $query->getFilter('provider')?->get(), schemaId: $schemaId);
	}//end explicitSchemaSearched()

	/**
	 * The target of a search over every searchable schema, chunked; null when none is left.
	 *
	 * @param ISearchQuery $query  The search query, for its provider filter and term.
	 * @param SearchScopes $scopes The parsed scopes.
	 *
	 * @return array|null The target.
	 *
	 * @psalm-return array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool}|null
	 */
	private function searchableSchemasTarget(ISearchQuery $query, SearchScopes $scopes): ?array {
		$searchableIds = $this->searchableIdsFor(query: $query, scopes: $scopes);
		if (empty($searchableIds) === true) {
			return null;
		}

		return $this->target(
			arm: [
				'chunks' => array_chunk($this->indexNarrowed(schemaIds: $searchableIds, query: $query), self::SCHEMA_CHUNK_SIZE),
				'schema' => null,
				'schemaIds' => array_values(array_map('intval', $searchableIds)),
				'filesOnly' => $scopes->filesOnly,
			],
			query: $query
		);
	}//end searchableSchemasTarget()

	/**
	 * The searchable schema ids, narrowed by the scopes and by the provider identity the query names.
	 *
	 * @param ISearchQuery $query  The search query, for its provider filter.
	 * @param SearchScopes $scopes The parsed scopes.
	 *
	 * @return array<int, int> The schema ids.
	 */
	private function searchableIdsFor(ISearchQuery $query, SearchScopes $scopes): array {
		return $this->narrowedToIdentity(
			schemaIds: $this->narrowedSearchableIds(scopes: $scopes),
			identity: $query->getFilter('provider')?->get()
		);
	}//end searchableIdsFor()

	/**
	 * The searchable schemas the object arm opens: the ones the search index says can hold a hit.
	 *
	 * Only the object arm is narrowed; the file arm keeps every searchable
	 * schema. Without the file arm a file match widens the object search,
	 * which the index cannot see, so nothing is narrowed then.
	 *
	 * @param array<int, int|string> $schemaIds The searchable schema ids.
	 * @param ISearchQuery           $query     The query, for its term.
	 *
	 * @return array<int, int> The schema ids to search.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	private function indexNarrowed(array $schemaIds, ISearchQuery $query): array {
		$schemaIds = array_values(array_map('intval', $schemaIds));
		if ($this->indexNarrowing === null || $this->fileHits === null) {
			return $schemaIds;
		}

		$term = $query->getFilter('term')?->get();
		if (is_string($term) === false) {
			return $schemaIds;
		}

		return $this->indexNarrowing->narrow(schemaIds: $schemaIds, term: $term);
	}//end indexNarrowed()

	/**
	 * The search target, with the schema ids the file arm searches narrowed by a register named by slug.
	 *
	 * @param array        $arm   The object arm's schema chunks, the schema filter, the schemas searched and
	 *                            whether only files are searched.
	 * @param ISearchQuery $query The query, for its register filter.
	 *
	 * @psalm-param array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, filesOnly: bool} $arm
	 *
	 * @return array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool}
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
	 */
	private function target(array $arm, ISearchQuery $query): array {
		$register = trim((string)($query->getFilter('register')?->get() ?? ''));
		$registerFilter = null;
		if ($register !== '' && ctype_digit($register) === true) {
			$registerFilter = (int)$register;
		}

		return [
			'chunks' => $arm['chunks'],
			'schema' => $arm['schema'],
			'schemaIds' => $this->fileSchemaIds(schemaIds: $arm['schemaIds'], register: $register),
			'register' => $registerFilter,
			'filesOnly' => $arm['filesOnly'],
		];
	}//end target()

	/**
	 * The schema ids the file arm searches: narrowed to a register named by slug, unchanged otherwise.
	 *
	 * @param list<int> $schemaIds The schemas searched.
	 * @param string    $register  The trimmed register filter, empty when none; digits name an id.
	 *
	 * @return list<int> The schema ids.
	 */
	private function fileSchemaIds(array $schemaIds, string $register): array {
		if ($register === '' || ctype_digit($register) === true || $this->fileHits === null) {
			return $schemaIds;
		}

		return array_values(array_intersect($schemaIds, $this->schemaIdsInRegister(registerSlug: $register)));
	}//end fileSchemaIds()

	/**
	 * The searchable schema ids in the register a slug names.
	 *
	 * @param string $registerSlug The register slug, compared case-insensitively.
	 *
	 * @return list<int> The schema ids.
	 */
	private function schemaIdsInRegister(string $registerSlug): array {
		$inRegister = [];
		foreach ($this->describeSearchableSchemas() as $row) {
			if (strtolower((string)$row['register']) === strtolower($registerSlug)) {
				$inRegister[] = (int)$row['id'];
			}
		}

		return $inRegister;
	}//end schemaIdsInRegister()

	/**
	 * The searchable schema ids, narrowed by the declared scopes.
	 *
	 * 🔴 NARROWED BEFORE THE CHUNK LOOP, NEVER AFTER IT (D-4). Filtering the page
	 * afterwards would make a scoped search cost more than an unscoped one and
	 * would cut the page boundary before the unwanted rows were removed. An empty
	 * narrowing is a real answer, not a reason to widen back to everything.
	 *
	 * @param SearchScopes $scopes The scopes the caller declared
	 *
	 * @return array<int, int> The schema ids to search.
	 */
	private function narrowedSearchableIds(SearchScopes $scopes): array {
		$searchableIds = $this->schemaIds->getSearchableIds();
		if (empty($searchableIds) === true || $this->scopesNameTargets(scopes: $scopes) === false) {
			return $searchableIds;
		}

		$scoped = $scopes->narrowSchemas(schemas: $this->describeSearchableSchemas());
		return array_values(array_intersect($searchableIds, $scoped));
	}//end narrowedSearchableIds()

	/**
	 * Whether the scopes name apps, registers or schemas to look in. `files` alone says which
	 * hits to keep, not where to look, and no scope at all narrows nothing.
	 *
	 * @param SearchScopes $scopes The scopes the caller declared.
	 *
	 * @return bool True when the scopes narrow where to look.
	 */
	private function scopesNameTargets(SearchScopes $scopes): bool {
		return $scopes->apps !== [] || $scopes->registers !== [] || $scopes->schemas !== [];
	}//end scopesNameTargets()

	/**
	 * The schema ids narrowed to the pairs of one provider identity.
	 *
	 * No `provider` filter keeps the ids as they are, so a search of
	 * everything is unchanged. An identity id that names no identity narrows
	 * to nothing: searching an app that claimed nothing is an empty answer,
	 * never a widening back to everything. Narrowed before the chunk loop,
	 * like the scopes (D-4 of content-search-index).
	 *
	 * @param array<int, int> $schemaIds The searchable schema ids, already narrowed by the scopes.
	 * @param mixed           $identity  The `provider` filter value, or null for none.
	 *
	 * @return array<int, int> The schema ids of the identity's pairs.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	private function narrowedToIdentity(array $schemaIds, mixed $identity): array {
		if ($this->namesIdentity(identity: $identity) === false || empty($schemaIds) === true) {
			return $schemaIds;
		}

		$owned = $this->identitySchemaIds(identity: (string)$identity);
		return array_values(array_intersect($schemaIds, $owned));
	}//end narrowedToIdentity()

	/**
	 * Whether an explicitly filtered schema belongs to the requested identity.
	 *
	 * No `provider` filter keeps the schema. A schema reference this provider
	 * cannot resolve is kept too, so the search path refuses it by name.
	 *
	 * @param mixed    $identity The `provider` filter value, or null for none.
	 * @param int|null $schemaId The resolved schema id, or null when it did not resolve.
	 *
	 * @return bool True when the schema is searched.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	private function identityKeepsSchema(mixed $identity, ?int $schemaId): bool {
		if ($this->namesIdentity(identity: $identity) === false || $schemaId === null) {
			return true;
		}

		return in_array($schemaId, $this->identitySchemaIds(identity: (string)$identity), true);
	}//end identityKeepsSchema()

	/**
	 * Whether a `provider` filter value asks for one identity.
	 *
	 * @param mixed $identity The filter value.
	 *
	 * @return bool True when it is a non-empty string.
	 */
	private function namesIdentity(mixed $identity): bool {
		return is_string($identity) === true && trim($identity) !== '';
	}//end namesIdentity()

	/**
	 * The searchable schema ids whose pair belongs to an identity.
	 *
	 * A pair belongs to the app that claimed it, and an unclaimed pair to the
	 * OpenRegister identity, so the identities split the searchable schemas
	 * without overlap.
	 *
	 * @param string $identity The identity id.
	 *
	 * @return array<int, int> The schema ids; empty when the id names no identity.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	private function identitySchemaIds(string $identity): array {
		$wanted = $this->identities->byId(id: $identity);
		if ($wanted === null) {
			return [];
		}

		$ids = [];
		foreach ($this->describeSearchableSchemas() as $row) {
			$owner = $this->identities->forPair(registerSlug: $row['register'], schemaSlug: $row['slug']);
			if ($owner->id === $wanted->id) {
				$ids[] = $row['id'];
			}
		}

		return $ids;
	}//end identitySchemaIds()

	/**
	 * The searchable schemas with the slugs and apps a scope names them by.
	 *
	 * Described by {@see SearchScopeCatalog}, the same description the OCS
	 * capability advertises the scopes from, so a chip offered there is read
	 * the same way here. Fails soft to an empty list: the caller then narrows to
	 * nothing and answers an empty page, and the catalog says so at ERROR level.
	 *
	 * @return array<int, array{
	 *     id: int, slug: string, title: string, register: string, registerTitle: string,
	 *     apps: array<int, string>, schema: \OCA\OpenRegister\Db\Schema
	 * }> The schemas.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-accepts-scopes-and-advertises-them
	 */
	private function describeSearchableSchemas(): array {
		return $this->scopeCatalog->describe();
	}//end describeSearchableSchemas()
}//end class
