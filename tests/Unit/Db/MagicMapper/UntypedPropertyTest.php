<?php

/**
 * Untyped Property Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns;
use OCA\OpenRegister\Db\MagicMapper\UntypedProperty;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An untyped property keeps the JSON type of every value through a save and a read.
 */
class UntypedPropertyTest extends TestCase {
	private const LTS = ['title' => 'LTS', 'description' => 'Whether the cycle is long-term support, or the date it became one.'];

	public static function definitions(): array {
		return [
			'title and description only' => [self::LTS, true],
			'empty definition'           => [[], true],
			'typed'                      => [['type' => 'integer'], false],
			'nullable string'            => [['type' => ['string', 'null']], false],
			'format only'                => [['format' => 'date'], false],
			'reference'                  => [['$ref' => '#/components/schemas/x'], false],
			'items'                      => [['items' => ['type' => 'string']], false],
			'properties'                 => [['properties' => ['a' => []]], false],
			'translatable'               => [['translatable' => true], false],
			'encrypted'                  => [['x-openregister-encrypted' => true], false],
			'not an array'               => ['x', false],
		];
	}//end definitions()

	#[DataProvider('definitions')]
	public function testWhatCountsAsUntyped(mixed $definition, bool $untyped): void {
		$this->assertSame($untyped, UntypedProperty::applies(config: $definition));
	}//end testWhatCountsAsUntyped()

	public function testAnUntypedPropertyGetsANullableJsonColumn(): void {
		$columns = new MagicSchemaColumns(logger: $this->createMock(LoggerInterface::class));

		$this->assertSame(['name' => 'lts', 'type' => 'json', 'nullable' => true, 'untyped' => true], $columns->forProperty(propertyName: 'lts', propertyConfig: self::LTS));
		$this->assertFalse($columns->forProperty(propertyName: 'lts', propertyConfig: self::LTS + ['required' => true])['nullable']);
	}//end testAnUntypedPropertyGetsANullableJsonColumn()

	public function testATypedPropertyKeepsItsColumn(): void {
		$columns = new MagicSchemaColumns(logger: $this->createMock(LoggerInterface::class));

		$this->assertSame('integer', $columns->forProperty(propertyName: 'count', propertyConfig: ['type' => 'integer'])['type']);
		$this->assertNotSame('json', $columns->forProperty(propertyName: 'name', propertyConfig: ['type' => 'string', 'maxLength' => 50])['type']);
	}//end testATypedPropertyKeepsItsColumn()

	public static function values(): array {
		return [
			'false'       => [false, 'false'],
			'true'        => [true, 'true'],
			'date string' => ['2024-11-01', '"2024-11-01"'],
			'number'      => [12, '12'],
			'list'        => [['a', 'b/c'], '["a","b/c"]'],
			'null'        => [null, null],
		];
	}//end values()

	#[DataProvider('values')]
	public function testASaveStoresTheJsonTextAndAReadReturnsTheSameType(mixed $value, ?string $stored): void {
		$schema = new Schema();
		$schema->setProperties(['lts' => self::LTS]);
		$columns = new MagicPropertyColumns(
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$row = $columns->forObject(data: ['lts' => $value], schema: $schema);

		$this->assertSame(['lts' => $stored], $row);
		$this->assertSame($value, (new SchemaTypeConverter())->convertValue(value: $row['lts'], schemaType: SchemaTypeConverterInterface::UNTYPED));
	}//end testASaveStoresTheJsonTextAndAReadReturnsTheSameType()

	public function testABulkSaveStoresTheSameJsonText(): void {
		$schema = new Schema();
		$schema->setProperties(['lts' => self::LTS, 'name' => ['type' => 'string']]);
		$columns = new MagicBulkPropertyColumns(dateTimeNormalizer: $this->createMock(DateTimeNormalizerInterface::class));

		$this->assertSame(['lts' => 'false', 'name' => 'x'], $columns->of(object: ['lts' => false, 'name' => 'x'], schema: $schema));
		$this->assertSame(['lts' => '"2024-11-01"'], $columns->of(object: ['lts' => '2024-11-01'], schema: $schema));
		$this->assertSame(['lts' => null], $columns->of(object: ['lts' => ''], schema: $schema));
	}//end testABulkSaveStoresTheSameJsonText()

	public function testARowWrittenBeforeTheChangeReadsAsItsText(): void {
		$converter = new SchemaTypeConverter();

		$this->assertSame('plain text', $converter->convertValue(value: 'plain text', schemaType: SchemaTypeConverterInterface::UNTYPED));
		$this->assertSame('2024-11-01', $converter->convertValue(value: '2024-11-01', schemaType: SchemaTypeConverterInterface::UNTYPED));
	}//end testARowWrittenBeforeTheChangeReadsAsItsText()
}//end class
