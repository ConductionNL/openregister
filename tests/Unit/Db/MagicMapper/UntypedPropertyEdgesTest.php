<?php

/**
 * Untyped Property Edges Test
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
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicIndexDeclarations;
use OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns;
use OCA\OpenRegister\Db\MagicMapper\UntypedProperty;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The edges of an untyped property: an empty string in a NOT NULL column, and the indexes it never gets.
 */
#[CoversClass(UntypedProperty::class)]
#[CoversClass(MagicIndexDeclarations::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
class UntypedPropertyEdgesTest extends TestCase {
	private const OPTIONAL = ['title' => 'LTS'];

	private const REQUIRED = ['title' => 'LTS', 'required' => true];

	public function testAnEmptyStringIsKeptAsAnEmptyJsonStringInANotNullColumn(): void {
		$this->assertSame('""', UntypedProperty::stored('', true));
		$this->assertNull(UntypedProperty::stored('', false));
		$this->assertNull(UntypedProperty::stored(null, true));
	}//end testAnEmptyStringIsKeptAsAnEmptyJsonStringInANotNullColumn()

	public function testARequiredUntypedPropertyKeepsAnEmptyStringOnTheSingleSavePath(): void {
		$schema = new Schema();
		$schema->setProperties(['lts' => self::REQUIRED, 'note' => self::OPTIONAL]);
		$columns = (new MagicPropertyColumns($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class)))
			->forObject(['lts' => '', 'note' => ''], $schema);

		$this->assertSame('""', $columns['lts']);
		$this->assertNull($columns['note']);
	}//end testARequiredUntypedPropertyKeepsAnEmptyStringOnTheSingleSavePath()

	public function testARequiredUntypedPropertyKeepsAnEmptyStringOnTheBulkSavePath(): void {
		$schema = new Schema();
		$schema->setProperties(['lts' => self::REQUIRED, 'note' => self::OPTIONAL]);
		$columns = (new MagicBulkPropertyColumns(dateTimeNormalizer: $this->createMock(DateTimeNormalizerInterface::class)))
			->of(object: ['lts' => '', 'note' => ''], schema: $schema);

		$this->assertSame('""', $columns['lts']);
		$this->assertNull($columns['note']);
	}//end testARequiredUntypedPropertyKeepsAnEmptyStringOnTheBulkSavePath()

	public function testALegacyPlainTextValueReadsAsTheJsonItSpells(): void {
		$converter = new SchemaTypeConverter();
		$untyped   = SchemaTypeConverterInterface::UNTYPED;

		$this->assertSame(5, $converter->convertValue(value: '5', schemaType: $untyped));
		$this->assertTrue($converter->convertValue(value: 'true', schemaType: $untyped));
		$this->assertNull($converter->convertValue(value: 'null', schemaType: $untyped));
		$this->assertSame('2024-11-01', $converter->convertValue(value: '2024-11-01', schemaType: $untyped));
	}//end testALegacyPlainTextValueReadsAsTheJsonItSpells()

	public function testAnIndexedUntypedPropertyGetsNoSortIndex(): void {
		$declarations = new MagicIndexDeclarations();

		$this->assertFalse($declarations->wantsSortIndex(self::OPTIONAL + ['indexed' => true]));
		$this->assertTrue($declarations->wantsSortIndex(['type' => 'string', 'indexed' => true]));
		$this->assertFalse($declarations->wantsSortIndex(['type' => 'string', 'indexed' => true, 'facetable' => true]));
	}//end testAnIndexedUntypedPropertyGetsNoSortIndex()

	public function testACompositeIndexNamingAnUntypedPropertyDeclaresNoIndex(): void {
		$schema = new Schema();
		$schema->setProperties(['code' => ['type' => 'string'], 'lts' => self::OPTIONAL, 'year' => ['type' => 'integer']]);
		$schema->setConfiguration([Schema::INDEXES_ANNOTATION => [['code', 'lts'], ['code', 'year']]]);

		$this->assertSame([['code', 'year']], (new MagicIndexDeclarations())->compositeIndexColumns($schema));
	}//end testACompositeIndexNamingAnUntypedPropertyDeclaresNoIndex()
}//end class
