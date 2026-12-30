<?php

/**
 * An untyped schema property is stored in a JSON column and reads back with the
 * JSON type each object wrote, so a boolean and a date string are both kept.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\MagicMapper\MagicIndexDeclarations;
use OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns;
use OCA\OpenRegister\Db\MagicMapper\UntypedProperty;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Column, write and read of a property that declares no type.
 */
class UntypedPropertyStorageTest extends TestCase {

	/**
	 * The untyped `lts` property of the integriq fragment that motivated the change.
	 *
	 * @var array<string,string>
	 */
	private const LTS = ['title' => 'LTS', 'description' => 'Whether the cycle is a long-term support release.'];

	/**
	 * An untyped property gets a nullable JSON column, without the unknown-type warning.
	 *
	 * @return void
	 */
	public function testAnUntypedPropertyGetsAJsonColumn(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$column = (new MagicSchemaColumns(logger: $logger))->forProperty(propertyName: 'lts', propertyConfig: self::LTS);

		$this->assertSame(['name' => 'lts', 'type' => 'json', 'nullable' => true, 'untyped' => true], $column);
	}//end testAnUntypedPropertyGetsAJsonColumn()

	/**
	 * A typed property and a property with only a format keep their own columns.
	 *
	 * @return void
	 */
	public function testTypedAndFormattedPropertiesKeepTheirColumns(): void {
		$columns = new MagicSchemaColumns(logger: $this->createMock(LoggerInterface::class));

		$this->assertSame('integer', $columns->forProperty(propertyName: 'n', propertyConfig: ['type' => 'integer'])['type']);
		$this->assertNotSame('json', $columns->forProperty(propertyName: 'd', propertyConfig: ['format' => 'date'])['type']);
		$this->assertFalse(UntypedProperty::applies(config: ['type' => ['string', 'null']]));
		$this->assertTrue(UntypedProperty::applies(config: self::LTS));
	}//end testTypedAndFormattedPropertiesKeepTheirColumns()

	/**
	 * Values of every scalar shape written to an untyped property.
	 *
	 * @return array<string,array{mixed,string}>
	 */
	public static function shapes(): array {
		return [
			'false'       => [false, 'false'],
			'true'        => [true, 'true'],
			'date string' => ['2024-11-01', '"2024-11-01"'],
			'digits'      => ['1', '"1"'],
			'integer'     => [7, '7'],
			'list'        => [['a', 'b'], '["a","b"]'],
		];
	}//end shapes()

	/**
	 * Each value is stored as JSON and reads back with the JSON type it was written with.
	 *
	 * @param mixed  $value  The written value.
	 * @param string $stored The column value.
	 *
	 * @return void
	 */
	#[DataProvider('shapes')]
	public function testAValueRoundTripsWithItsOwnType(mixed $value, string $stored): void {
		$schema = new Schema();
		$schema->setProperties(['lts' => self::LTS]);
		$columns = (new MagicPropertyColumns($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class)))
			->forObject(['lts' => $value], $schema);

		$this->assertSame($stored, $columns['lts']);
		$this->assertSame($value, (new SchemaTypeConverter())->convertValue(value: $columns['lts'], schemaType: SchemaTypeConverterInterface::UNTYPED));
	}//end testAValueRoundTripsWithItsOwnType()

	/**
	 * A value that is not JSON text, written before the column became JSON, reads as stored.
	 *
	 * @return void
	 */
	public function testAnOlderPlainTextValueReadsAsStored(): void {
		$converter = new SchemaTypeConverter();

		$this->assertSame('not json', $converter->convertValue(value: 'not json', schemaType: SchemaTypeConverterInterface::UNTYPED));
		$this->assertNull($converter->convertValue(value: null, schemaType: SchemaTypeConverterInterface::UNTYPED));
	}//end testAnOlderPlainTextValueReadsAsStored()

	/**
	 * An empty string is stored as NULL on the single save path, as the bulk path does.
	 *
	 * @return void
	 */
	public function testAnEmptyStringIsStoredAsNull(): void {
		$schema = new Schema();
		$schema->setProperties(['lts' => self::LTS]);
		$columns = (new MagicPropertyColumns($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class)))
			->forObject(['lts' => ''], $schema);

		$this->assertNull($columns['lts']);
	}//end testAnEmptyStringIsStoredAsNull()

	/**
	 * A required untyped property gets no equality index: PostgreSQL has no btree index on JSON.
	 *
	 * @return void
	 */
	public function testARequiredUntypedPropertyGetsNoEqualityIndex(): void {
		$schema = new Schema();
		$schema->setRequired(['lts', 'code']);
		$declarations = new MagicIndexDeclarations();

		$this->assertFalse($declarations->wantsEqualityIndex($schema, ['lts', self::LTS]));
		$this->assertTrue($declarations->wantsEqualityIndex($schema, ['code', ['type' => 'string']]));
	}//end testARequiredUntypedPropertyGetsNoEqualityIndex()
}//end class
