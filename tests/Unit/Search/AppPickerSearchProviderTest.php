<?php

/**
 * Unit tests for AppPickerSearchProvider.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SearchResultEntryFormatterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\AppPickerSearchProvider;
use OCA\OpenRegister\Search\ObjectsChunkSearch;
use OCA\OpenRegister\Search\ObjectsProviderOutput;
use OCA\OpenRegister\Search\SearchableSchemaIds;
use OCA\OpenRegister\Service\Reference\AppRoute\AppPickerDeclaration;
use OCP\DB\Exception as DbException;
use OCP\IL10N;
use OCP\IUser;
use OCP\Search\IFilter;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResultEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins that an app's picker search reads only its declared schemas, in one query with RBAC and multitenancy.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
#[CoversClass(AppPickerSearchProvider::class)]
final class AppPickerSearchProviderTest extends TestCase {

	/**
	 * The object-store calls, in order.
	 *
	 * @var list<array{query: array<string, mixed>, rbac: bool, multitenancy: bool}>
	 */
	private array $calls = [];

	/**
	 * How often a schema slug was looked up.
	 *
	 * @var int
	 */
	private int $lookups = 0;

	/**
	 * The provider for pipelinq's lead and client schemas (ids 7 and 9); `invoice` does not exist.
	 *
	 * @param list<array<string, mixed>> $rows  What the object store returns.
	 * @param list<string>               $slugs The declared schema slugs.
	 *
	 * @return AppPickerSearchProvider
	 */
	private function provider(array $rows=[], array $slugs=['lead', 'client']): AppPickerSearchProvider {
		$schemaMapper = $this->createStub(type: SchemaMapperInterface::class);
		$schemaMapper->method('find')->willReturnCallback(
			function (string $slug): Schema {
				$this->lookups++;
				$ids = ['lead' => 7, 'client' => 9];
				if (isset($ids[$slug]) === false) {
					throw new DbException('no schema '.$slug);
				}

				$schema = new Schema();
				$schema->setId($ids[$slug]);
				return $schema;
			}
		);
		$catalog = $this->createStub(type: RegisterSchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemaMapper);

		$formatter = $this->createStub(type: SearchResultEntryFormatterInterface::class);
		$formatter->method('format')->willReturnCallback(
			static fn (array $row, ?string $term): SearchResultEntry => new SearchResultEntry('', (string)$row['name'], (string)$term, (string)$row['url'])
		);
		$output = new ObjectsProviderOutput(
			l10n: $this->createStub(type: IL10N::class),
			resultFormatter: $formatter,
			logger: $this->createStub(type: LoggerInterface::class)
		);

		$objects = $this->createStub(type: ObjectOperationsInterface::class);
		$objects->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query, bool $_rbac, bool $_multitenancy) use ($rows): array {
				$this->calls[] = ['query' => $query, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return ['results' => $rows, 'total' => count($rows)];
			}
		);
		$container = $this->createStub(type: ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$targets = array_map(static fn (string $slug): array => ['register' => 'pipelinq', 'schema' => $slug], $slugs);

		return new AppPickerSearchProvider(
			appId: 'pipelinq',
			appName: 'Pipelinq',
			declaration: new AppPickerDeclaration(targets: $targets),
			schemas: new SearchableSchemaIds(catalog: $catalog, output: $output),
			chunkSearch: new ObjectsChunkSearch(container: $container, output: $output),
			output: $output
		);
	}//end provider()

	/**
	 * A picker query for a term with the given page size.
	 *
	 * @param string $term  The term.
	 * @param int    $limit The page size the picker asks for.
	 *
	 * @return ISearchQuery
	 */
	private function query(string $term, int $limit=5): ISearchQuery {
		$filter = $this->createStub(type: IFilter::class);
		$filter->method('get')->willReturn($term);

		$query = $this->createStub(type: ISearchQuery::class);
		$query->method('getFilter')->willReturnCallback(static fn (string $name): ?IFilter => ($name === 'term' ? $filter : null));
		$query->method('getLimit')->willReturn($limit);
		$query->method('getCursor')->willReturn(null);

		return $query;
	}//end query()

	/**
	 * Searching "Acme" reads the lead and client schemas in one query, with RBAC and multitenancy, and returns the app links.
	 *
	 * @return void
	 */
	public function testTheDeclaredSchemasAreSearchedInOneQuery(): void {
		$rows   = [
			['name' => 'Acme lead', 'url' => '/apps/pipelinq/leads/1'],
			['name' => 'Acme client', 'url' => '/apps/pipelinq/clients/2'],
		];
		$result = $this->provider(rows: $rows)->search(user: $this->createStub(type: IUser::class), query: $this->query(term: 'Acme'))->jsonSerialize();

		$this->assertCount(1, $this->calls);
		$this->assertSame([7, 9], $this->calls[0]['query']['@self']['schema']);
		$this->assertSame('Acme', $this->calls[0]['query']['_search']);
		$this->assertTrue($this->calls[0]['rbac']);
		$this->assertTrue($this->calls[0]['multitenancy']);
		$this->assertSame('Pipelinq', $result['name']);
		$this->assertSame(['/apps/pipelinq/leads/1', '/apps/pipelinq/clients/2'], array_map(static fn (SearchResultEntry $entry): string => $entry->jsonSerialize()['resourceUrl'], $result['entries']));
	}//end testTheDeclaredSchemasAreSearchedInOneQuery()

	/**
	 * A full page is paginated from the picker's own page size; slugs are looked up once per request.
	 *
	 * @return void
	 */
	public function testAFullPageIsPaginatedAndSlugsAreReadOnce(): void {
		$rows     = [['name' => 'A', 'url' => '/a'], ['name' => 'B', 'url' => '/b']];
		$provider = $this->provider(rows: $rows);

		$first = $provider->search(user: $this->createStub(type: IUser::class), query: $this->query(term: 'a', limit: 2))->jsonSerialize();
		$provider->search(user: $this->createStub(type: IUser::class), query: $this->query(term: 'b', limit: 2));

		$this->assertTrue($first['isPaginated']);
		$this->assertSame(2, $first['cursor']);
		$this->assertSame(2, $this->lookups);
	}//end testAFullPageIsPaginatedAndSlugsAreReadOnce()

	/**
	 * A declared schema that does not exist is left out; with none left the store is not read.
	 *
	 * @return void
	 */
	public function testMissingSchemasAreLeftOut(): void {
		$this->provider(slugs: ['lead', 'invoice'])->search(user: $this->createStub(type: IUser::class), query: $this->query(term: 'x'));
		$this->assertSame([7], $this->calls[0]['query']['@self']['schema']);

		$this->calls = [];
		$result      = $this->provider(slugs: ['invoice'])->search(user: $this->createStub(type: IUser::class), query: $this->query(term: 'x'))->jsonSerialize();
		$this->assertSame([], $this->calls);
		$this->assertSame([], $result['entries']);
	}//end testMissingSchemasAreLeftOut()

	/**
	 * The provider is named after the app and stays out of the top-bar search.
	 *
	 * @return void
	 */
	public function testIdentity(): void {
		$provider = $this->provider();

		$this->assertSame('openregister_objects_app_pipelinq', $provider->getId());
		$this->assertSame('Pipelinq', $provider->getName());
		$this->assertNull($provider->getOrder(route: 'files.view.index', routeParameters: []));
	}//end testIdentity()
}//end class
