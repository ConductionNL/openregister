<?php

/**
 * ApiCallKeysTest — the factory builds the key it is given, field for field.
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
use OCA\OpenRegister\Db\ApiCallKeys;
use OCA\OpenRegister\Db\ApiCallRoute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ApiCallKeys::class)]
#[UsesClass(\OCA\OpenRegister\Db\ApiCallKey::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\ApiCallRoute::class)]
class ApiCallKeysTest extends TestCase {

	public function testTheKeyCarriesEachField(): void {
		$key = ApiCallKeys::of(principal: 'leverancier', call: new ApiCallRoute('/api/objects/{id}', 'GET'), apiVersion: '2');

		$this->assertEquals(new ApiCallKey('leverancier', new ApiCallRoute('/api/objects/{id}', 'GET'), '2'), $key);
		$this->assertSame(['leverancier', '/api/objects/{id}', 'GET', '2'], [$key->principal, $key->route, $key->method, $key->apiVersion]);
	}//end testTheKeyCarriesEachField()
}//end class
