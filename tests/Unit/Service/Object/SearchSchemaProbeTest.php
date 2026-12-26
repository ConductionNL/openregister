<?php

/**
 * SearchSchemaProbe: what a search needs to know about the schema it runs on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the search schema probe.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup;
use OCA\OpenRegister\Service\Object\SearchSchemaProbe;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers the schema lookup (by id, by slug within the searched register) and the two probes.
 */
class SearchSchemaProbeTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemas;

	private RegisterMapperInterface&MockObject $registers;

	private SearchSchemaProbe $probe;

	protected function setUp(): void {
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->probe     = new SearchSchemaProbe(
			schemas: new SearchQuerySchemaLookup(schemaMapper: $this->schemas, registerMapper: $this->registers)
		);
	}

	private function schema(?string $objectSource=null, array $properties=[]): Schema {
		$schema = new Schema();
		if ($objectSource !== null) {
			$schema->setConfiguration(['x-openregister-object-source' => ['provider' => $objectSource]]);
		}

		$schema->setProperties($properties);
		return $schema;
	}

	public function testAnIdIsLookedUpWithoutRbacOrMultitenancy(): void {
		$schema = $this->schema();
		$this->schemas->expects($this->once())->method('find')
			->with(12, [], false, false)
			->willReturn($schema);

		$this->assertSame($schema, $this->probe->schemaOrNull(12));
	}

	public function testASlugResolvesAmongTheSearchedRegistersSchemasFirst(): void {
		$own      = $this->schema();
		$register = new Register();
		$register->setSchemas([3, 4]);
		$this->registers->expects($this->once())->method('find')->with(7, false, false)->willReturn($register);
		$this->schemas->expects($this->once())->method('findBySlugInIds')->with('person', [3, 4])->willReturn($own);
		$this->schemas->expects($this->never())->method('find');

		$this->assertSame($own, $this->probe->schemaOrNull('person', 7));
	}

	public function testWithSeveralRegistersASlugIsLookedUpGlobally(): void {
		$global = $this->schema();
		$this->registers->expects($this->never())->method('find');
		$this->schemas->expects($this->once())->method('find')->with('person', [], false, false)->willReturn($global);

		$this->assertSame($global, $this->probe->schemaOrNull('person', [7, 8]));
	}

	public function testALookupFailureGivesNull(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('not found'));

		$this->assertNull($this->probe->schemaOrNull(99));
		$this->assertNull($this->probe->schemaOrNull('missing', [1, 2]));
	}

	public function testASchemaWithAnObjectSourceIsReported(): void {
		$this->schemas->method('find')->willReturnCallback(
			fn (int|string $id): Schema => ($id === 1 ? $this->schema(objectSource: 'sql') : $this->schema())
		);

		$this->assertTrue($this->probe->schemaHasObjectSource(1));
		$this->assertFalse($this->probe->schemaHasObjectSource(2));
	}

	public function testNoOrSeveralSchemasHaveNoObjectSource(): void {
		$this->schemas->expects($this->never())->method('find');

		$this->assertFalse($this->probe->schemaHasObjectSource(null));
		$this->assertFalse($this->probe->schemaHasObjectSource([1, 2]));
	}

	public function testAnUnknownSchemaHasNoObjectSource(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('not found'));

		$this->assertFalse($this->probe->schemaHasObjectSource(5));
	}

	public function testAFilterPropertyInAnyOfTheSchemasIsFound(): void {
		$this->schemas->method('find')->willReturnCallback(
			fn (int|string $id): Schema => ($id === 2 ? $this->schema(properties: ['filter' => ['type' => 'string']]) : $this->schema(properties: ['name' => []]))
		);

		$this->assertTrue($this->probe->schemaDeclaresFilterProperty([1, 2]));
		$this->assertTrue($this->probe->schemaDeclaresFilterProperty(2));
		$this->assertFalse($this->probe->schemaDeclaresFilterProperty([1, 3]));
		$this->assertFalse($this->probe->schemaDeclaresFilterProperty(null));
	}
}
