<?php

/**
 * ApiCallRouteTest — the route and method a key is built from land in the key's own columns.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ApiCallKey;
use OCA\OpenRegister\Db\ApiCallRoute;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\ApiCallRoute
 * @covers \OCA\OpenRegister\Db\ApiCallKey
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ApiCallRouteTest extends TestCase {

	public function testTheRouteCarriesItsPatternAndMethod(): void {
		$call = new ApiCallRoute(route: '/api/objects/{id}', method: 'PUT');

		$this->assertSame(['/api/objects/{id}', 'PUT'], [$call->route, $call->method]);
	}//end testTheRouteCarriesItsPatternAndMethod()

	public function testTheKeyTakesRouteAndMethodFromTheRouteAndKeepsTheOtherColumns(): void {
		$key = new ApiCallKey(principal: 'leverancier', call: new ApiCallRoute(route: '/api/objects', method: 'POST'), apiVersion: '3', client: 'openregister-client-ts/1.4.0');

		$this->assertSame(
			['leverancier', '/api/objects', 'POST', '3', 'openregister-client-ts/1.4.0'],
			[$key->principal, $key->route, $key->method, $key->apiVersion, $key->client]
		);
	}//end testTheKeyTakesRouteAndMethodFromTheRouteAndKeepsTheOtherColumns()

	public function testTwoRoutesThatDifferOnlyInMethodGiveDifferentKeys(): void {
		$get  = new ApiCallKey(principal: 'alice', call: new ApiCallRoute(route: '/api/objects', method: 'GET'), apiVersion: '1');
		$post = new ApiCallKey(principal: 'alice', call: new ApiCallRoute(route: '/api/objects', method: 'POST'), apiVersion: '1');

		$this->assertNotEquals($get, $post);
		$this->assertSame('', $get->client);
	}//end testTwoRoutesThatDifferOnlyInMethodGiveDifferentKeys()
}//end class
