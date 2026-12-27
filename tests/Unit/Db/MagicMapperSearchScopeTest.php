<?php

/**
 * The register and schema scope a paginated search reads from its query: `@self` first, then the
 * underscore key, then the bare key; a list of schemas moves from schemaId to schemaIds.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Characterisation of MagicMapper::paginatedSearchScope().
 */
class MagicMapperSearchScopeTest extends TestCase {

	/**
	 * The scope of a query.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return array<string, mixed> The scope.
	 */
	private function scopeOf(array $query): array {
		$reflection = new ReflectionClass(MagicMapper::class);
		$mapper     = $reflection->newInstanceWithoutConstructor();
		$method     = $reflection->getMethod('paginatedSearchScope');

		return $method->invoke($mapper, $query);
	}//end scopeOf()

	/**
	 * An empty query has no scope.
	 *
	 * @return void
	 */
	public function testAnEmptyQueryHasNoScope(): void {
		self::assertSame(
			['registerId' => null, 'schemaId' => null, 'schemaIds' => null, 'registerIds' => null],
			$this->scopeOf([])
		);
	}//end testAnEmptyQueryHasNoScope()

	/**
	 * The `@self` entry wins over the underscore key, which wins over the bare key.
	 *
	 * @return void
	 */
	public function testSelfWinsOverTheUnderscoreAndBareKeys(): void {
		$scope = $this->scopeOf(['@self' => ['register' => 1, 'schema' => 2], '_register' => 3, 'register' => 4, '_schema' => 5, 'schema' => 6]);
		self::assertSame(1, $scope['registerId']);
		self::assertSame(2, $scope['schemaId']);

		$scope = $this->scopeOf(['_register' => 3, 'register' => 4, '_schema' => 5, 'schema' => 6]);
		self::assertSame(3, $scope['registerId']);
		self::assertSame(5, $scope['schemaId']);

		$scope = $this->scopeOf(['register' => 4, 'schema' => 6]);
		self::assertSame(4, $scope['registerId']);
		self::assertSame(6, $scope['schemaId']);
	}//end testSelfWinsOverTheUnderscoreAndBareKeys()

	/**
	 * A list under the schema key becomes the schema list, and the single schema is cleared.
	 *
	 * @return void
	 */
	public function testAListOfSchemasMovesToSchemaIds(): void {
		$scope = $this->scopeOf(['schema' => [7, 8], '_schemas' => [9]]);
		self::assertNull($scope['schemaId']);
		self::assertSame([7, 8], $scope['schemaIds']);

		$scope = $this->scopeOf(['@self' => ['schemas' => [1, 2], 'registers' => [3]]]);
		self::assertSame([1, 2], $scope['schemaIds']);
		self::assertSame([3], $scope['registerIds']);
	}//end testAListOfSchemasMovesToSchemaIds()
}//end class
