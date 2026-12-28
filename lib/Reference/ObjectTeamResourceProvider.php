<?php

/**
 * OpenRegister team resource provider.
 *
 * Puts the objects a team owns on that team's own Nextcloud page. Only schemas
 * declaring `x-openregister-team-resources` take part; an object belongs to the
 * teams its declared owning-team property names. Listing goes through the
 * object search with RBAC and multitenancy on, so a reader sees only the
 * objects they may read, one page at a time.
 *
 * @category Reference
 * @package  OCA\OpenRegister\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Reference;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface;
use OCP\IL10N;
use OCP\Teams\ITeamResourceProvider;
use OCP\Teams\TeamResource;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Lists, per team, the objects of opted-in schemas that the team owns.
 *
 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The 13th type is the container that defers the
 *     object services to first use (Nextcloud builds every team resource provider on each page
 *     render); each other type is the provider contract or a value it returns.
 */
final class ObjectTeamResourceProvider implements ITeamResourceProvider {

	/**
	 * Objects on one page.
	 *
	 * @var integer
	 */
	public const PAGE_LIMIT = 25;

	/**
	 * The object search and read, resolved on first use.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objects = null;

	/**
	 * The schemas, resolved on first use.
	 *
	 * @var SchemaCatalogInterface|null
	 */
	private ?SchemaCatalogInterface $catalog = null;

	/**
	 * Name, icon and link of an object, resolved on first use.
	 *
	 * @var ObjectSearchResultFormatterInterface|null
	 */
	private ?ObjectSearchResultFormatterInterface $formatter = null;

	/**
	 * Constructor.
	 *
	 * The object services come from the container on first use, not here:
	 * Nextcloud builds every team resource provider on every page render
	 * (the Teams capability reads each provider's id), and the object
	 * search graph is the largest part of that work. Listing a team page
	 * resolves them as before.
	 *
	 * @param ContainerInterface $container Resolves the object search, the schema catalogue and the result formatter.
	 * @param IL10N              $l10n      Translations.
	 * @param LoggerInterface    $logger    Logger.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The object search and read, access applied.
	 *
	 * @return ObjectOperationsInterface The object operations.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->objects ??= $this->container->get(ObjectOperationsInterface::class);
	}//end objects()

	/**
	 * The schemas, for their declarations.
	 *
	 * @return SchemaCatalogInterface The schema catalogue.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	private function catalog(): SchemaCatalogInterface {
		return $this->catalog ??= $this->container->get(SchemaCatalogInterface::class);
	}//end catalog()

	/**
	 * Name, icon and link of an object.
	 *
	 * @return ObjectSearchResultFormatterInterface The result formatter.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	private function formatter(): ObjectSearchResultFormatterInterface {
		return $this->formatter ??= $this->container->get(ObjectSearchResultFormatterInterface::class);
	}//end formatter()

	/**
	 * The provider id.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister';
	}//end getId()

	/**
	 * The provider name shown on the team page.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	#[\Override]
	public function getName(): string {
		return $this->l10n->t('Open Register');
	}//end getName()

	/**
	 * The provider icon, the app's own.
	 *
	 * @return string The SVG markup, or an empty string when it cannot be read.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	#[\Override]
	public function getIconSvg(): string {
		$path = __DIR__ . '/../../img/app-dark.svg';
		if (is_readable($path) === false) {
			return '';
		}

		$svg = file_get_contents($path);
		if ($svg === false) {
			return '';
		}

		return $svg;
	}//end getIconSvg()

	/**
	 * The first page of objects the team owns.
	 *
	 * The team page asks without a cursor, so it gets one page; the rest is
	 * reached through {@see self::listPage()}.
	 *
	 * @param string $teamId The team.
	 *
	 * @return list<TeamResource> The objects on the first page.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	#[\Override]
	public function getSharedWith(string $teamId): array {
		return $this->listPage(teamId: $teamId)->resources;
	}//end getSharedWith()

	/**
	 * One page of the objects a team owns, with the cursor of the next page.
	 *
	 * Schemas are walked in id order and each is searched for objects whose
	 * declared owning-team property names the team. The cursor is the schema
	 * and the offset inside it where the next page starts; an unreadable
	 * cursor starts from the beginning.
	 *
	 * @param string                                $teamId The team.
	 * @param array{cursor?: string|null, limit?: int} $page   The cursor a previous page returned (absent or null for the
	 *                                                         first page), and the objects per page, at most
	 *                                                         {@see self::PAGE_LIMIT} (absent for that maximum).
	 *
	 * @return TeamResourcePage The page.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	public function listPage(string $teamId, array $page=[]): TeamResourcePage {
		$limit = max(1, min(($page['limit'] ?? self::PAGE_LIMIT), self::PAGE_LIMIT));
		if (trim($teamId) === '') {
			return new TeamResourcePage(resources: [], nextCursor: null);
		}

		[$fromSchema, $offset] = self::position(cursor: ($page['cursor'] ?? null));
		$declared = $this->declaredSchemasFrom(fromSchema: $fromSchema);

		// The offset belongs to the cursor's schema; any later schema starts at its beginning.
		if (array_key_first($declared) !== $fromSchema) {
			$offset = 0;
		}

		return $this->walk(declared: $declared, page: ['teamId' => $teamId, 'offset' => $offset, 'limit' => $limit]);
	}//end listPage()

	/**
	 * Fill one page by walking the declared schemas in id order.
	 *
	 * @param array<int, TeamResourceDeclaration>             $declared The schemas from the cursor's schema on, by id.
	 * @param array{teamId: string, offset: int, limit: int} $page     The team, where to start inside the first schema,
	 *                                                                 and the objects on the page.
	 *
	 * @return TeamResourcePage The page.
	 */
	private function walk(array $declared, array $page): TeamResourcePage {
		['teamId' => $teamId, 'offset' => $offset, 'limit' => $limit] = $page;
		$schemaIds = array_keys($declared);
		$resources = [];
		foreach ($schemaIds as $index => $schemaId) {
			$query = new TeamResourceQuery(teamId: $teamId, schemaId: $schemaId, teamProperty: $declared[$schemaId]->teamProperty);
			$slice = $this->search(query: $query, window: ['limit' => ($limit - count($resources)), 'offset' => $offset]);
			$resources = array_merge($resources, array_map(fn (mixed $row): TeamResource => $this->resource(row: $row), $slice->rows));
			if (count($resources) >= $limit) {
				return new TeamResourcePage(resources: $resources, nextCursor: $slice->nextCursor(nextSchemaId: ($schemaIds[($index + 1)] ?? null)));
			}

			// Only the first schema resumes inside; every later one starts at its beginning.
			$offset = 0;
		}

		return new TeamResourcePage(resources: $resources, nextCursor: null);
	}//end walk()

	/**
	 * Whether an object belongs to a team, read from its owning-team property.
	 *
	 * @param string $teamId     The team.
	 * @param string $resourceId The object's uuid.
	 *
	 * @return bool True when the object's declared property names the team.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-the-provider-answers-whether-one-object-belongs-to-a-team-req-ptr-002
	 */
	#[\Override]
	public function isSharedWithTeam(string $teamId, string $resourceId): bool {
		return in_array(trim($teamId), $this->getTeamsForResource(resourceId: $resourceId), true);
	}//end isSharedWithTeam()

	/**
	 * The teams an object belongs to, read from its owning-team property.
	 *
	 * The object is read with the caller's access: an object they may not read,
	 * or that does not exist, belongs to no team as far as they can tell. An
	 * object of a schema without the declaration belongs to none.
	 *
	 * @param string $resourceId The object's uuid.
	 *
	 * @return list<string> The team ids.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-the-provider-answers-whether-one-object-belongs-to-a-team-req-ptr-002
	 */
	#[\Override]
	public function getTeamsForResource(string $resourceId): array {
		try {
			$object = $this->readableObject(resourceId: $resourceId);
			if ($object === null) {
				return [];
			}

			$declaration = TeamResourceDeclaration::of(schema: $this->catalog()->schemas()->find(id: $object->getSchema()));
		} catch (\Throwable $e) {
			$this->logUnreadable(resourceId: $resourceId, error: $e);
			return [];
		}

		return ($declaration?->teamsOf(objectData: $object->getObject()) ?? []);
	}//end getTeamsForResource()

	/**
	 * Log that an object is not readable for the caller, so it belongs to no team.
	 *
	 * @param string     $resourceId The object's uuid.
	 * @param \Throwable $error      Why it could not be read.
	 *
	 * @return void
	 */
	private function logUnreadable(string $resourceId, \Throwable $error): void {
		$this->logger->debug(
			'[ObjectTeamResourceProvider] Object {id} is not readable here, so it belongs to no team: {error}',
			['id' => $resourceId, 'error' => $error->getMessage()]
		);
	}//end logUnreadable()

	/**
	 * An object read with the caller's access, or null when it does not exist or has no schema.
	 *
	 * @param string $resourceId The object's uuid.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @throws \Throwable When the object cannot be read.
	 */
	private function readableObject(string $resourceId): ?ObjectEntity {
		// Resolving team membership is a lookup, not a person opening the record: no audit read row.
		$object = $this->objects()->find(
			id: $resourceId,
			options: new ObjectFindOptions(audit: false),
			_rbac: true,
			_multitenancy: true
		);
		if ($object === null || $object->getSchema() === null) {
			return null;
		}

		return $object;
	}//end readableObject()

	/**
	 * The declared schemas from one schema id on, by id in ascending order.
	 *
	 * @param int $fromSchema The lowest schema id to keep.
	 *
	 * @return array<int, TeamResourceDeclaration> The declarations by schema id.
	 */
	private function declaredSchemasFrom(int $fromSchema): array {
		return array_filter(
			$this->declaredSchemas(),
			static fn (int $schemaId): bool => $schemaId >= $fromSchema,
			ARRAY_FILTER_USE_KEY
		);
	}//end declaredSchemasFrom()

	/**
	 * The schemas declaring team-page appearance, by id in ascending order.
	 *
	 * @return array<int, TeamResourceDeclaration> The declarations by schema id.
	 */
	private function declaredSchemas(): array {
		$declared = [];
		foreach ($this->allSchemas() as $schema) {
			$declaration = TeamResourceDeclaration::of(schema: $schema);
			if ($declaration !== null && $schema->getId() !== null) {
				$declared[(int)$schema->getId()] = $declaration;
			}
		}

		ksort($declared);
		return $declared;
	}//end declaredSchemas()

	/**
	 * Every schema the caller may see, or none (logged) when they cannot be read.
	 *
	 * @return Schema[] The schemas.
	 */
	private function allSchemas(): array {
		try {
			return $this->catalog()->schemas()->findAll();
		} catch (\Throwable $e) {
			$this->logger->error(
				'[ObjectTeamResourceProvider] Failed to read the schemas, so no team resources are listed: {error}',
				['error' => $e->getMessage(), 'exception' => $e]
			);
			return [];
		}
	}//end allSchemas()

	/**
	 * One window of one schema's objects owned by the team, access applied.
	 *
	 * A failing search is logged and gives no rows, so the other schemas still answer.
	 *
	 * @param TeamResourceQuery              $query  The team, schema and owning-team property.
	 * @param array{limit: int, offset: int} $window How many to fetch, and where to start.
	 *
	 * @return TeamResourceSlice The rows, where they end and the schema's total for the team.
	 */
	private function search(TeamResourceQuery $query, array $window): TeamResourceSlice {
		['limit' => $limit, 'offset' => $offset] = $window;
		$page = $this->page(query: $query, limit: $limit, offset: $offset);

		$rows = array_values(array_slice(($page['results'] ?? []), 0, $limit));
		$found = new TeamResourceFound(rows: $rows, total: (int)($page['total'] ?? 0));
		return new TeamResourceSlice(start: new TeamResourcePosition(schemaId: $query->schemaId, offset: $offset), found: $found);
	}//end search()

	/**
	 * One page of a schema's objects for the team, or an empty page when the search fails.
	 *
	 * A schema that cannot be searched is logged and answers nothing, so the other
	 * schemas on the team page still answer.
	 *
	 * @param TeamResourceQuery $query  The schema and the team.
	 * @param int               $limit  The most rows to read.
	 * @param int               $offset The rows to skip.
	 *
	 * @return array<string, mixed> The paginated search result, empty on failure.
	 */
	private function page(TeamResourceQuery $query, int $limit, int $offset): array {
		try {
			return $this->objects()->searchObjectsPaginated(
				query: $query->toSearchQuery(limit: $limit, offset: $offset),
				_rbac: true,
				_multitenancy: true
			);
		} catch (\Throwable $e) {
			$this->logSearchFailure(schemaId: $query->schemaId, error: $e);
			return [];
		}
	}//end page()

	/**
	 * Log that one schema could not be listed for a team page.
	 *
	 * @param int        $schemaId The schema.
	 * @param \Throwable $error    Why the search failed.
	 *
	 * @return void
	 */
	private function logSearchFailure(int $schemaId, \Throwable $error): void {
		$this->logger->error(
			'[ObjectTeamResourceProvider] Listing schema {schema} for a team page failed; the other schemas still answer: {error}',
			['schema' => $schemaId, 'error' => $error->getMessage(), 'exception' => $error]
		);
	}//end logSearchFailure()

	/**
	 * A team resource for one search row: its name, icon and link.
	 *
	 * @param mixed $row An object as the search returns it.
	 *
	 * @return TeamResource The resource.
	 */
	private function resource(mixed $row): TeamResource {
		$entry = $this->formatter()->format(result: $row, term: null)->jsonSerialize();
		$icon  = (string)($entry['thumbnailUrl'] ?? '');
		if ($icon === '') {
			$icon = null;
		}

		return new TeamResource(
			teamResourceProvider: $this,
			resourceId: self::uuidOf(row: $row),
			label: (string)($entry['title'] ?? ''),
			url: (string)($entry['resourceUrl'] ?? ''),
			iconURL: $icon
		);
	}//end resource()

	/**
	 * The uuid of a search row.
	 *
	 * @param mixed $row An object as the search returns it.
	 *
	 * @return string The uuid, or an empty string when it carries none.
	 */
	private static function uuidOf(mixed $row): string {
		if ($row instanceof ObjectEntity) {
			return (string)($row->getUuid() ?? '');
		}

		$self = (array)($row['@self'] ?? []);
		return (string)($self['id'] ?? $row['id'] ?? $self['uuid'] ?? '');
	}//end uuidOf()

	/**
	 * Where a cursor says the next page starts.
	 *
	 * @param string|null $cursor The cursor.
	 *
	 * @return array{0: int, 1: int} The schema id and the offset inside it.
	 */
	private static function position(?string $cursor): array {
		if ($cursor === null || preg_match('/\A(\d+):(\d+)\z/', $cursor, $match) !== 1) {
			return [0, 0];
		}

		return [(int)$match[1], (int)$match[2]];
	}//end position()
}//end class
