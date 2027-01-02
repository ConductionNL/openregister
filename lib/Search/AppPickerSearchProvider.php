<?php

/**
 * The search behind one app's own Smart Picker entry.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use Psr\Container\ContainerInterface;

/**
 * Searches only the schemas an app declared under `references.picker`, in one query.
 *
 * The query runs through the same pipeline as the generic `openregister_objects`
 * provider (ObjectsChunkSearch, so RBAC, multitenancy, the published predicate
 * and soft-delete exclusion apply unchanged), with the declared schema ids as
 * one chunk. It is hidden from the top-bar search (order null): the Smart
 * Picker asks it by id, and the top bar already has the generic provider.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
final class AppPickerSearchProvider implements IProvider {

	/**
	 * The prefix of the provider id; the app id follows.
	 */
	public const PREFIX = 'openregister_objects_app_';

	/**
	 * The declared schemas' ids, once resolved in this request.
	 *
	 * @var list<int>|null
	 */
	private ?array $schemaIds = null;

	/**
	 * Constructor.
	 *
	 * @param AppPickerSearchScope  $scope       The app, its name and the schema slugs it declared.
	 * @param SearchableSchemaIds   $schemas     Resolves a schema slug to its id.
	 * @param ObjectsChunkSearch    $chunkSearch The object search pipeline.
	 * @param ObjectsProviderOutput $output      The result formatter and logger.
	 */
	public function __construct(
		private readonly AppPickerSearchScope $scope,
		private readonly SearchableSchemaIds $schemas,
		private readonly ObjectsChunkSearch $chunkSearch,
		private readonly ObjectsProviderOutput $output,
	) {
	}//end __construct()

	/**
	 * One app's search provider over the generic provider's pipeline, built from the app container.
	 *
	 * @param ContainerInterface   $container The app container.
	 * @param AppPickerSearchScope $scope     The app, its name and the schema slugs it declared.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public static function fromContainer(ContainerInterface $container, AppPickerSearchScope $scope): self {
		$output  = $container->get(ObjectsProviderOutput::class);
		$schemas = new SearchableSchemaIds(catalog: $container->get(RegisterSchemaCatalogInterface::class), output: $output);

		return new self(
			scope: $scope,
			schemas: $schemas,
			chunkSearch: new ObjectsChunkSearch(container: $container, output: $output),
			output: $output
		);
	}//end fromContainer()

	/**
	 * The provider id, `openregister_objects_app_<appId>`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getId(): string {
		return self::PREFIX.$this->scope->appId;
	}//end getId()

	/**
	 * The app's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getName(): string {
		return $this->scope->appName;
	}//end getName()

	/**
	 * Hidden from the top-bar search; the Smart Picker asks for it by id.
	 *
	 * @param string               $route           The current route.
	 * @param array<string, mixed> $routeParameters The current route's parameters.
	 *
	 * @return int|null
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface names the route; the answer does not depend on it.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getOrder(string $route, array $routeParameters): ?int {
		return null;
	}//end getOrder()

	/**
	 * One page of hits in the declared schemas that the user may read.
	 *
	 * @param IUser        $user  The searching user; the pipeline reads the session user for RBAC.
	 * @param ISearchQuery $query The term and the page window.
	 *
	 * @return SearchResult
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) RBAC reads the session user inside the pipeline, as for the generic provider.
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchResult's named constructors are Nextcloud's way to build the answer.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$schemaIds = $this->schemaIds();
		if ($schemaIds === []) {
			return SearchResult::complete(name: $this->scope->appName, entries: []);
		}

		$page  = $this->pageOf(query: $query);
		$found = $this->chunkSearch->searchChunks(query: $page, schemaChunks: [$schemaIds]);

		return $this->resultOf(entries: $this->entriesOf(results: $found['results'], term: $page->search), page: $page);
	}//end search()

	/**
	 * The search entries of the hits, each linked the way the generic provider links it (the app's deep link).
	 *
	 * @param array<int, mixed> $results The pipeline rows.
	 * @param string|null       $term    The search term.
	 *
	 * @return list<\OCP\Search\SearchResultEntry>
	 */
	private function entriesOf(array $results, ?string $term): array {
		$entries = [];
		foreach ($results as $result) {
			$entries[] = $this->output->resultFormatter->format(result: $result, term: $term);
		}

		return $entries;
	}//end entriesOf()

	/**
	 * The result under the app's name, paginated when the page is full.
	 *
	 * @param list<\OCP\Search\SearchResultEntry> $entries The entries.
	 * @param ListQuery                            $page    The page that was asked for.
	 *
	 * @return SearchResult
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchResult's named constructors are Nextcloud's way to build the answer.
	 */
	private function resultOf(array $entries, ListQuery $page): SearchResult {
		if (count($entries) >= $page->limit) {
			return SearchResult::paginated($this->scope->appName, $entries, (($page->offset ?? 0) + $page->limit));
		}

		return SearchResult::complete(name: $this->scope->appName, entries: $entries);
	}//end resultOf()

	/**
	 * The ids of the declared schemas that exist, resolved once.
	 *
	 * @return list<int>
	 */
	private function schemaIds(): array {
		if ($this->schemaIds !== null) {
			return $this->schemaIds;
		}

		$ids = [];
		foreach ($this->scope->schemaSlugs as $slug) {
			$id = $this->schemas->schemaIdOf(reference: $slug);
			if ($id !== null) {
				$ids[] = $id;
			}
		}

		$this->schemaIds = array_values(array_unique($ids));
		return $this->schemaIds;
	}//end schemaIds()

	/**
	 * The requested page: the term as a full-text search with a snippet, at most the picker's page size.
	 *
	 * @param ISearchQuery $query The term and the page window.
	 *
	 * @return ListQuery
	 */
	private function pageOf(ISearchQuery $query): ListQuery {
		$term    = trim((string)($query->getFilter('term')?->get() ?? ''));
		$filters = [];
		if ($term !== '') {
			$filters = ['_search' => $term, '_snippet' => true];
		}

		[$limit, $offset] = (new ObjectsSearchWindow())->pageWindow(query: $query);

		if ($term === '') {
			return new ListQuery(limit: $limit, offset: $offset);
		}

		return new ListQuery(limit: $limit, offset: $offset, filters: $filters, search: $term);
	}//end pageOf()
}//end class
