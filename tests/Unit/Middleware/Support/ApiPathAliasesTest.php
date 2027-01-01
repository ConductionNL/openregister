<?php

/**
 * ApiPathAliasesTest: every unversioned API route is also served under
 * `/api/v1/`, and the old paths keep working.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\ApiPathAliases;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\StandardProtocolPaths::class)]
class ApiPathAliasesTest extends TestCase {

	/**
	 * Paths and their successor, null when the path is not deprecated.
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function successors(): array {
		return [
			'object list'          => ['/api/objects/a/b', '/api/v1/objects/a/b'],
			'request path'         => ['/apps/openregister/api/registers/1', '/apps/openregister/api/v1/registers/1'],
			'renamed multipart'    => ['/api/objects/a/b/c/filesMultipart', '/api/v1/objects/a/b/c/files-multipart'],
			'kebab multipart'      => ['/api/objects/a/b/c/files-multipart', '/api/v1/objects/a/b/c/files-multipart'],
			'already v1'           => ['/api/v1/objects/a/b', null],
			'already v2'           => ['/api/v2/audit', null],
			'versioned family'     => ['/api/mcp/v1/discover', null],
			'protocol'             => ['/api/graphql', null],
			'versions listing'     => ['/api/versions', '/api/v1/versions'],
			'page shell'           => ['/apps/openregister/registers', null],
		];
	}//end successors()

	/**
	 * Each path has the expected successor.
	 *
	 * @param string      $path      The path.
	 * @param string|null $successor The expected successor.
	 *
	 * @return void
	 */
	#[DataProvider('successors')]
	public function testTheSuccessorOfAPath(string $path, ?string $successor): void {
		$this->assertSame($successor, ApiPathAliases::successorOf(path: $path));
		$this->assertSame($successor !== null, ApiPathAliases::isDeprecated(path: $path));
	}//end testTheSuccessorOfAPath()

	/**
	 * Routes and resources gain `/api/v1/` aliases after the originals, which stay as they were.
	 *
	 * @return void
	 */
	public function testAliasesAreAddedAfterTheOriginals(): void {
		$original = [
			'resources' => ['Registers' => ['url' => 'api/registers']],
			'routes'    => [
				['name' => 'objects#index', 'url' => '/api/objects/{register}/{schema}', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+']],
				['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'PUT', 'postfix' => 'put'],
				['name' => 'files#createMultipart', 'url' => '/api/objects/{register}/{schema}/{id}/filesMultipart', 'verb' => 'POST'],
				['name' => 'mcpServer#handle', 'url' => '/api/mcp', 'verb' => 'POST'],
				['name' => 'auditQuery#query', 'url' => '/api/v2/audit', 'verb' => 'GET'],
				['name' => 'dashboard#page', 'url' => '/', 'verb' => 'GET'],
			],
		];

		$declared = ApiPathAliases::withVersionedAliases(routes: $original);

		$this->assertSame($original['resources'], $declared['resources']);
		$this->assertSame($original['routes'], array_slice($declared['routes'], 0, 6));
		$this->assertSame(
			[
				[
					'name'         => 'objects#index',
					'url'          => '/api/v1/objects/{register}/{schema}',
					'verb'         => 'GET',
					'requirements' => ['register' => '[^/]+'],
					'postfix'      => 'v1',
				],
				['name' => 'settings#update', 'url' => '/api/v1/settings', 'verb' => 'PUT', 'postfix' => 'putv1'],
				['name' => 'registers#index', 'url' => '/api/v1/registers', 'verb' => 'GET', 'postfix' => 'v1'],
				['name' => 'registers#show', 'url' => '/api/v1/registers/{id}', 'verb' => 'GET', 'postfix' => 'v1'],
				['name' => 'registers#create', 'url' => '/api/v1/registers', 'verb' => 'POST', 'postfix' => 'v1'],
				['name' => 'registers#update', 'url' => '/api/v1/registers/{id}', 'verb' => 'PUT', 'postfix' => 'v1'],
				['name' => 'registers#destroy', 'url' => '/api/v1/registers/{id}', 'verb' => 'DELETE', 'postfix' => 'v1'],
			],
			array_slice($declared['routes'], 6)
		);
	}//end testAliasesAreAddedAfterTheOriginals()

	/**
	 * A route and its `/api/v1/` alias are one route whose `action` variable carries the prefix.
	 *
	 * @return void
	 */
	public function testVersionedPathsFoldEachPairIntoOneRoute(): void {
		$original = [
			'resources' => ['Registers' => ['url' => 'api/registers']],
			'routes'    => [
				['name' => 'objects#index', 'url' => '/api/objects/{register}/{schema}', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+']],
				['name' => 'files#createMultipart', 'url' => '/api/objects/{register}/{schema}/{id}/filesMultipart', 'verb' => 'POST'],
				['name' => 'mcpServer#handle', 'url' => '/api/mcp', 'verb' => 'POST'],
				['name' => 'dashboard#page', 'url' => '/', 'verb' => 'GET'],
			],
		];

		$folded = ApiPathAliases::withVersionedPaths(routes: $original);

		$this->assertArrayNotHasKey('resources', $folded);
		$this->assertSame(
			[
				'name'         => 'objects#index',
				'url'          => '/api{action}/objects/{register}/{schema}',
				'verb'         => 'GET',
				'requirements' => ['register' => '[^/]+', 'action' => '(?:/v1)?'],
				'defaults'     => ['action' => ''],
			],
			$folded['routes'][0]
		);
		$this->assertSame(array_slice($original['routes'], 1), array_slice($folded['routes'], 1, 3));
		$this->assertCount(9, $folded['routes']);
		$this->assertSame(
			[
				'name'         => 'registers#show',
				'url'          => '/api{action}/registers/{id}',
				'verb'         => 'GET',
				'resource'     => 'Registers',
				'requirements' => ['action' => '(?:/v1)?'],
				'defaults'     => ['action' => ''],
			],
			$folded['routes'][5]
		);
	}//end testVersionedPathsFoldEachPairIntoOneRoute()

	/**
	 * Written out, a folded declaration lists the same paths and route keys as the aliased one.
	 *
	 * @return void
	 */
	public function testExpandedListsWhatTheAliasesListed(): void {
		$original = [
			'resources' => ['Registers' => ['url' => 'api/registers']],
			'routes'    => [
				['name' => 'objects#index', 'url' => '/api/objects/{register}/{schema}', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+']],
				['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'PUT', 'postfix' => 'put', 'defaults' => ['x' => 'y']],
				['name' => 'auditQuery#query', 'url' => '/api/v2/audit', 'verb' => 'GET'],
			],
		];

		$this->assertSame(
			ApiPathAliases::withVersionedAliases(routes: $original),
			ApiPathAliases::expanded(routes: ApiPathAliases::withVersionedPaths(routes: $original))
		);
	}//end testExpandedListsWhatTheAliasesListed()

	/**
	 * The fold depends on Nextcloud's router dropping `action` before the controller runs.
	 *
	 * @return void
	 */
	public function testTheVersionVariableIsTheKeyTheRouterDrops(): void {
		$this->assertSame('action', ApiPathAliases::VERSION_VARIABLE);
		$this->assertSame('/api{action}', ApiPathAliases::FOLDED_PREFIX);
	}//end testTheVersionVariableIsTheKeyTheRouterDrops()

	/**
	 * The shipped routes.php serves every unversioned API route under `/api/v1/` too, under a new route name.
	 *
	 * @return void
	 */
	public function testTheShippedRoutesHaveVersionedAliases(): void {
		$declared = \OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes::expanded();
		$byKey    = [];
		foreach ($declared['routes'] as $route) {
			$byKey[$route['verb'].' '.$route['url']] = $route;
		}

		$this->assertArrayHasKey('POST /api/objects/{register}/{schema}/{id}/filesMultipart', $byKey);
		$this->assertArrayHasKey('POST /api/objects/{register}/{schema}/{id}/files-multipart', $byKey);
		$this->assertSame('files#createMultipart', $byKey['POST /api/v1/objects/{register}/{schema}/{id}/files-multipart']['name']);
		$this->assertArrayNotHasKey('POST /api/v1/objects/{register}/{schema}/{id}/filesMultipart', $byKey);
		$this->assertArrayHasKey('GET /api/v1/registers/{id}', $byKey);
		$this->assertArrayHasKey('GET /api/v1/openapi.json', $byKey);
		$this->assertArrayNotHasKey('POST /api/v1/mcp', $byKey);
		$this->assertArrayNotHasKey('GET /api/v1/v2/audit', $byKey);

		$aliasNames    = [];
		$originalNames = [];
		foreach (array_keys($declared['resources']) as $resource) {
			foreach (['index', 'show', 'create', 'update', 'destroy'] as $action) {
				$originalNames[] = strtolower($resource.'#'.$action);
			}
		}

		foreach ($declared['routes'] as $route) {
			if (str_starts_with($route['url'], '/api/v1/') === true) {
				$aliasNames[] = strtolower($route['name'].$route['postfix']);
				continue;
			}

			$originalNames[] = strtolower($route['name'].($route['postfix'] ?? ''));

			$this->assertStringStartsNotWith(
				'/api/{',
				'/'.ltrim($route['url'], '/'),
				'an unversioned route must not be able to match an /api/v1/ path'
			);
			if (ApiPathAliases::isDeprecated(path: $route['url']) === true && str_ends_with($route['url'], 'filesMultipart') === false) {
				$alias = $byKey[$route['verb'].' /api/v1'.substr('/'.ltrim($route['url'], '/'), 4)] ?? null;
				$this->assertNotNull($alias, $route['verb'].' '.$route['url'].' has no /api/v1/ alias');
				$this->assertSame($route['requirements'] ?? null, $alias['requirements'] ?? null);
				$this->assertSame($route['defaults'] ?? null, $alias['defaults'] ?? null);
			}
		}

		$this->assertGreaterThan(500, count($aliasNames));
		$this->assertSame(
			[],
			array_values(array_intersect($aliasNames, $originalNames)),
			'an alias reuses an existing route name'
		);
		$this->assertSame(count($aliasNames), count(array_unique($aliasNames)));
	}//end testTheShippedRoutesHaveVersionedAliases()

	/**
	 * A resource that is already versioned, or a protocol, gains no alias.
	 *
	 * @return void
	 */
	public function testAResourceThatIsNotDeprecatedGainsNoAlias(): void {
		$original = [
			'resources' => [
				'Things'  => ['url' => '/api/v1/things'],
				'Graphql' => ['url' => 'api/graphql'],
			],
			'routes'    => [],
		];

		$this->assertSame(expected: $original, actual: ApiPathAliases::withVersionedAliases(routes: $original));
	}//end testAResourceThatIsNotDeprecatedGainsNoAlias()

	/**
	 * Folding keeps a resource that is already versioned, or a protocol, as a resource: nothing to fold.
	 *
	 * @return void
	 */
	public function testFoldingKeepsAResourceThatIsNotDeprecated(): void {
		$original = [
			'resources' => [
				'Things'  => ['url' => '/api/v1/things'],
				'Graphql' => ['url' => 'api/graphql'],
			],
			'routes'    => [],
		];

		$this->assertSame(expected: $original, actual: ApiPathAliases::withVersionedPaths(routes: $original));
	}//end testFoldingKeepsAResourceThatIsNotDeprecated()
}//end class
