<?php

/**
 * SearchSchemaProbe: the quiet schema lookups an object search asks before it parses its parameters.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup;
use OCA\OpenRegister\Service\Object\SearchSchemaProbe;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-both-filter-spellings-mean-the-same-filter-on-object-search-and-the-aggregations
 */
class SearchSchemaProbeTest extends TestCase {

	/**
	 * The schema mapper, mocked.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * The register mapper, mocked.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface&MockObject $registers;

	/**
	 * The class under test.
	 *
	 * @var SearchSchemaProbe
	 */
	private SearchSchemaProbe $probe;

	protected function setUp(): void {
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->probe = new SearchSchemaProbe(
			schemas: new SearchQuerySchemaLookup(schemaMapper: $this->schemas, registerMapper: $this->registers)
		);
	}

	private function schema(array $properties = [], ?array $objectSource = null): Schema&MockObject {
		$schema = $this->createMock(Schema::class);
		$schema->method('getProperties')->willReturn($properties);
		$schema->method('getObjectSource')->willReturn($objectSource);
		return $schema;
	}

	public function testANumericReferenceIsFoundWithoutRbacOrMultitenancy(): void {
		$schema = $this->schema();
		$this->schemas->expects($this->once())->method('find')
			->with(7, [], false, false)
			->willReturn($schema);

		$this->assertSame($schema, $this->probe->schemaOrNull(7));
	}

	public function testASlugResolvesAmongTheSearchedRegistersOwnSchemasFirst(): void {
		$own = $this->schema();
		$register = new Register();
		$register->setSchemas([3, 4]);
		$this->registers->method('find')->willReturn($register);
		$this->schemas->expects($this->once())->method('findBySlugInIds')
			->with('meeting', [3, 4])
			->willReturn($own);
		$this->schemas->expects($this->never())->method('find');

		$this->assertSame($own, $this->probe->schemaOrNull('meeting', 'decidesk'));
	}

	public function testAnArrayOfRegistersLooksTheSchemaUpGlobally(): void {
		$schema = $this->schema();
		$this->registers->expects($this->never())->method('find');
		$this->schemas->expects($this->once())->method('find')->willReturn($schema);

		$this->assertSame($schema, $this->probe->schemaOrNull('meeting', ['decidesk', 'other']));
	}

	public function testAMissingSchemaIsNull(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('none'));

		$this->assertNull($this->probe->schemaOrNull(99));
	}

	public function testAnArrayOrNullSchemaHasNoObjectSource(): void {
		$this->schemas->expects($this->never())->method('find');

		$this->assertFalse($this->probe->schemaHasObjectSource(null));
		$this->assertFalse($this->probe->schemaHasObjectSource([1, 2]));
	}

	public function testASchemaWithADeclaredSourceHasAnObjectSource(): void {
		$this->schemas->method('find')->willReturn($this->schema(objectSource: ['provider' => 'ldap']));

		$this->assertTrue($this->probe->schemaHasObjectSource(5));
	}

	public function testASchemaWithoutADeclaredSourceHasNone(): void {
		$this->schemas->method('find')->willReturn($this->schema());

		$this->assertFalse($this->probe->schemaHasObjectSource(5));
	}

	public function testAnUnknownSchemaHasNoObjectSource(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('none'));

		$this->assertFalse($this->probe->schemaHasObjectSource(5));
	}

	public function testAnySchemaInTheListDeclaringFilterCounts(): void {
		$this->schemas->method('find')->willReturnCallback(fn (int|string $id): Schema => match ($id) {
			1 => $this->schema(properties: ['title' => []]),
			2 => $this->schema(properties: ['filter' => ['type' => 'string']]),
		});

		$this->assertTrue($this->probe->schemaDeclaresFilterProperty([1, 2]));
		$this->assertFalse($this->probe->schemaDeclaresFilterProperty(1));
	}

	public function testNoSchemaDeclaresFilterWhenNoneIsGivenOrFound(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('none'));

		$this->assertFalse($this->probe->schemaDeclaresFilterProperty(null));
		$this->assertFalse($this->probe->schemaDeclaresFilterProperty([1]));
	}
}
