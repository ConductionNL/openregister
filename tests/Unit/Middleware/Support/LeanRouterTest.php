<?php

/**
 * LeanRouterTest: the lean entry point serves exactly the list, show and create shapes of ADR-015.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\LeanRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanRouter::class)]
#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanRoute::class)]
class LeanRouterTest extends TestCase {

	/**
	 * Served requests: method, URI, action, URL parameters, normal-stack path.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: array<string, string>}>
	 */
	public static function served(): array {
		return [
			'list'             => ['GET', '/apps/openregister/api/v2/objects/perf/item', 'index', ['register' => 'perf', 'schema' => 'item']],
			'list with query'  => ['GET', '/apps/openregister/api/v2/objects/perf/item?_limit=5&n=2', 'index', ['register' => 'perf', 'schema' => 'item']],
			'behind index.php' => ['GET', '/index.php/apps/openregister/api/v2/objects/perf/item/', 'index', ['register' => 'perf', 'schema' => 'item']],
			'show'             => ['GET', '/apps/openregister/api/v2/objects/perf/item/9aac0c58-f674-42dc-b2c0-5b697386b6e6', 'show', ['register' => 'perf', 'schema' => 'item', 'id' => '9aac0c58-f674-42dc-b2c0-5b697386b6e6']],
			'create'           => ['POST', '/apps/openregister/api/v2/objects/perf/item', 'create', ['register' => 'perf', 'schema' => 'item']],
			'encoded id'       => ['GET', '/apps/openregister/api/v2/objects/perf/item/a%20b', 'show', ['register' => 'perf', 'schema' => 'item', 'id' => 'a b']],
			'v1 list'          => ['GET', '/apps/openregister/api/v1/objects/perf/item', 'index', ['register' => 'perf', 'schema' => 'item']],
			'v1 show'          => ['GET', '/index.php/apps/openregister/api/v1/objects/perf/item/1', 'show', ['register' => 'perf', 'schema' => 'item', 'id' => '1']],
		];
	}//end served()

	/**
	 * Requests the lean path does not serve.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function notServed(): array {
		return [
			'v1 create'        => ['POST', '/apps/openregister/api/v1/objects/perf/item'],
			'v1 sub-route'     => ['GET', '/apps/openregister/api/v1/objects/perf/item/1/uses'],
			'other api'        => ['GET', '/apps/openregister/api/v2/audit'],
			'register only'    => ['GET', '/apps/openregister/api/v2/objects/perf'],
			'update'           => ['PUT', '/apps/openregister/api/v2/objects/perf/item/1'],
			'patch'            => ['PATCH', '/apps/openregister/api/v2/objects/perf/item/1'],
			'post on object'   => ['POST', '/apps/openregister/api/v2/objects/perf/item/1'],
			'delete'           => ['DELETE', '/apps/openregister/api/v2/objects/perf/item/1'],
			'delete list'      => ['DELETE', '/apps/openregister/api/v2/objects/perf/item'],
			'sub-route'        => ['GET', '/apps/openregister/api/v2/objects/perf/item/1/uses'],
			'by-key literal'   => ['GET', '/apps/openregister/api/v2/objects/perf/item/by-key'],
			'export literal'   => ['GET', '/apps/openregister/api/v2/objects/perf/item/export'],
			'other app'        => ['GET', '/apps/files/api/v2/objects/perf/item'],
		];
	}//end notServed()

	/**
	 * A served shape becomes its route.
	 *
	 * @param string                $method The method.
	 * @param string                $uri    The URI.
	 * @param string                $action The expected action.
	 * @param array<string, string> $params The expected URL parameters.
	 *
	 * @return void
	 */
	#[DataProvider('served')]
	public function testServedShapesMatch(string $method, string $uri, string $action, array $params): void {
		$route = (new LeanRouter())->match(method: $method, requestUri: $uri);

		$this->assertNotNull($route);
		$this->assertSame($action, $route->action);
		$this->assertSame($params, $route->urlParams);
		$this->assertSame('openregister.objects.' . $action . 'v1', $route->routeName());
		$this->assertSame($action === 'create', $route->writes());
	}//end testServedShapesMatch()

	/**
	 * Everything else falls back.
	 *
	 * @param string $method The method.
	 * @param string $uri    The URI.
	 *
	 * @return void
	 */
	#[DataProvider('notServed')]
	public function testOtherRequestsFallBack(string $method, string $uri): void {
		$this->assertNull((new LeanRouter())->match(method: $method, requestUri: $uri));
	}//end testOtherRequestsFallBack()

	/**
	 * Every literal one-segment sub-route of the collection in appinfo/routes.php is reserved, so the lean
	 * path never reads it as an object id.
	 *
	 * @return void
	 */
	public function testEveryLiteralSubRouteIsReserved(): void {
		$routes = (string)file_get_contents(__DIR__ . '/../../../../appinfo/routes.php');
		preg_match_all("#'url' => '/api/objects/\\{register\\}/\\{schema\\}/([a-z_-]+)'#", $routes, $matches);

		$this->assertNotEmpty($matches[1]);
		foreach (array_unique($matches[1]) as $literal) {
			$this->assertContains($literal, LeanRouter::RESERVED_IDS, $literal . ' must be reserved');
		}
	}//end testEveryLiteralSubRouteIsReserved()

	/**
	 * Only the normal v1 objects path counts as the default path (lean_api_default).
	 *
	 * @return void
	 */
	public function testDefaultPathIsTheV1ObjectsPath(): void {
		$this->assertTrue(LeanRouter::isDefaultPath(requestUri: '/apps/openregister/api/v1/objects/perf/item?_limit=5'));
		$this->assertTrue(LeanRouter::isDefaultPath(requestUri: '/index.php/apps/openregister/api/v1/objects/perf/item/1'));
		$this->assertFalse(LeanRouter::isDefaultPath(requestUri: '/apps/openregister/api/v2/objects/perf/item'));
		$this->assertFalse(LeanRouter::isDefaultPath(requestUri: '/apps/openregister/api/v1/audit'));
	}//end testDefaultPathIsTheV1ObjectsPath()
}//end class
