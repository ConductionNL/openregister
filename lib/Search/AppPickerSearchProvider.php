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
use OCA\OpenRegister\Reference\AppPickerReferenceProvider;
use OCA\OpenRegister\Service\Reference\AppRoute\AppPickerDeclaration;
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
	 * The declared schemas' ids, once resolved in this request.
	 *
	 * @var list<int>|null
	 */
	private ?array $schemaIds = null;

	/**
	 * Constructor.
	 *
	 * @param string                $appId       The app the entry is for.
	 * @param string                $appName     The app's name, the section title.
	 * @param AppPickerDeclaration  $declaration The schemas the app declared.
	 * @param SearchableSchemaIds   $schemas     Resolves a schema slug to its id.
	 * @param ObjectsChunkSearch    $chunkSearch The object search pipeline.
	 * @param ObjectsProviderOutput $output      The result formatter and logger.
	 */
	public function __construct(
		private readonly string $appId,
		private readonly string $appName,
		private readonly AppPickerDeclaration $declaration,
		private readonly SearchableSchemaIds $schemas,
		private readonly ObjectsChunkSearch $chunkSearch,
		private readonly ObjectsProviderOutput $output,
	) {
	}//end __construct()

	/**
	 * One app's search provider over the generic provider's pipeline, built from the app container.
	 *
	 * @param ContainerInterface   $container   The app container.
	 * @param string               $appId       The app.
	 * @param string               $appName     The app's name.
	 * @param AppPickerDeclaration $declaration The schemas it declared.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public static function fromContainer(
		ContainerInterface $container,
		string $appId,
		string $appName,
		AppPickerDeclaration $declaration,
	): self {
		$output = $container->get(ObjectsProviderOutput::class);

		return new self(
			appId: $appId,
			appName: $appName,
			declaration: $declaration,
			schemas: new SearchableSchemaIds(catalog: $container->get(RegisterSchemaCatalogInterface::class), output: $output),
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
		return AppPickerReferenceProvider::SEARCH_PREFIX.$this->appId;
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
		return $this->appName;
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
			return SearchResult::complete(name: $this->appName, entries: []);
		}

		$page  = $this->pageOf(query: $query);
		$found = $this->chunkSearch->searchChunks(query: $page, schemaChunks: [$schemaIds]);

		$entries = [];
		foreach ($found['results'] as $result) {
			$entries[] = $this->output->resultFormatter->format(result: $result, term: $page->search);
		}

		if (count($entries) >= $page->limit) {
			return SearchResult::paginated($this->appName, $entries, (($page->offset ?? 0) + $page->limit));
		}

		return SearchResult::complete(name: $this->appName, entries: $entries);
	}//end search()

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
		foreach ($this->declaration->schemaSlugs() as $slug) {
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
