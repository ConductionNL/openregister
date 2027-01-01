<?php

/**
 * Facet schema scope unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-discovery-via-facetable-parameter
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\FacetLookups;
use OCA\OpenRegister\Service\Object\FacetSchemaScope;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The schemas a facet query is scoped to.
 */
final class FacetSchemaScopeTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemas;

	protected function setUp(): void {
		parent::setUp();
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
	}

	private function scope(): FacetSchemaScope {
		return new FacetSchemaScope(lookups: new FacetLookups($this->createMock(MagicMapper::class), $this->schemas));
	}

	public function testThePluralSchemasKeyLoadsThoseIdsAsIntegers(): void {
		$this->schemas->expects($this->once())->method('findMultiple')->with([4, 5], false, false)->willReturn(['a', 'b']);

		$this->assertSame(['a', 'b'], $this->scope()->forQuery(['@self' => ['schemas' => ['4', '5']]]));
	}

	public function testASchemaIdListIsLoadedWithoutRbac(): void {
		$this->schemas->expects($this->once())->method('findMultiple')->with([7, 8], false, false)->willReturn(['x']);

		$this->assertSame(['x'], $this->scope()->forQuery(['@self' => ['schema' => [7, 8]]]));
	}

	public function testNoSchemaFilterReadsEverySchema(): void {
		$this->schemas->expects($this->once())->method('findAll')->willReturn(['all']);

		$this->assertSame(['all'], $this->scope()->forQuery([]));
	}

	public function testOneSchemaIdIsLoadedWithoutRbac(): void {
		$schema = $this->createMock(Schema::class);
		$this->schemas->expects($this->once())->method('find')->with(9, [], false, false)->willReturn($schema);

		$this->assertSame([$schema], $this->scope()->forQuery(['@self' => ['schema' => 9]]));
	}

	public function testAListOfRegistersDoesNotScopeASlug(): void {
		$schema = $this->createMock(Schema::class);
		$this->schemas->expects($this->once())->method('find')->with('permit', [], false, false)->willReturn($schema);

		$this->assertSame([$schema], $this->scope()->forQuery(['@self' => ['schema' => 'permit', 'register' => [1, 2]]]));
	}

	public function testASchemaThatCannotBeLoadedScopesToNone(): void {
		$this->schemas->method('find')->willThrowException(new \Exception('not found'));

		$this->assertSame([], $this->scope()->forQuery(['@self' => ['schema' => 9]]));
	}
}
