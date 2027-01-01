<?php

/**
 * SchemaAnnotation: one x-openregister-* annotation read from a schema's
 * configuration, as a value, a block, a written key and a label.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SchemaAnnotationTest extends TestCase {

	private const KEY = 'x-openregister-demo';

	private function schema(?array $configuration, string $slug='zaak'): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setProperties(['title' => ['type' => 'string']]);
		if ($configuration !== null) {
			$schema->setConfiguration($configuration);
		}

		return $schema;
	}//end schema()

	public function testABlockAnnotationIsReadAsABlock(): void {
		$annotation = new SchemaAnnotation(schema: $this->schema(configuration: [self::KEY => ['enabled' => true]]), key: self::KEY);

		$this->assertSame(expected: ['enabled' => true], actual: $annotation->value());
		$this->assertTrue(condition: $annotation->isBlock());
		$this->assertSame(expected: ['enabled' => true], actual: $annotation->block());
		$this->assertTrue(condition: $annotation->hasValue());
		$this->assertTrue(condition: $annotation->isWritten());
	}//end testABlockAnnotationIsReadAsABlock()

	public function testAScalarAnnotationIsAValueButNoBlock(): void {
		$annotation = new SchemaAnnotation(schema: $this->schema(configuration: [self::KEY => 'on']), key: self::KEY);

		$this->assertSame(expected: 'on', actual: $annotation->value());
		$this->assertFalse(condition: $annotation->isBlock());
		$this->assertSame(expected: [], actual: $annotation->block());
	}//end testAScalarAnnotationIsAValueButNoBlock()

	public function testAnExplicitNullIsWrittenButHasNoValue(): void {
		$annotation = new SchemaAnnotation(schema: $this->schema(configuration: [self::KEY => null, 'other' => 1]), key: self::KEY);

		$this->assertTrue(condition: $annotation->isWritten());
		$this->assertFalse(condition: $annotation->hasValue());
		$this->assertSame(expected: [], actual: $annotation->block());
	}//end testAnExplicitNullIsWrittenButHasNoValue()

	public function testASchemaWithoutConfigurationHasNothingWritten(): void {
		$annotation = new SchemaAnnotation(schema: $this->schema(configuration: null), key: self::KEY);

		$this->assertNull(actual: $annotation->value());
		$this->assertFalse(condition: $annotation->isWritten());
		$this->assertFalse(condition: $annotation->hasValue());
	}//end testASchemaWithoutConfigurationHasNothingWritten()

	public function testOtherKeysAreReadFromTheSameConfiguration(): void {
		$annotation = new SchemaAnnotation(schema: $this->schema(configuration: [self::KEY => 1, 'x-other' => 'b']), key: self::KEY);

		$this->assertSame(expected: 'b', actual: $annotation->configured(key: 'x-other'));
		$this->assertNull(actual: $annotation->configured(key: 'x-missing'));
	}//end testOtherKeysAreReadFromTheSameConfiguration()

	public function testTheShapePairsThePropertiesWithTheAnnotation(): void {
		$annotation = new SchemaAnnotation(schema: $this->schema(configuration: [self::KEY => ['a' => 1]]), key: self::KEY);

		$this->assertSame(
			expected: ['properties' => ['title' => ['type' => 'string']], self::KEY => ['a' => 1]],
			actual: $annotation->shape()
		);
	}//end testTheShapePairsThePropertiesWithTheAnnotation()

	public function testTheLabelNamesTheKeyAndTheSchemaSlug(): void {
		$annotation = new SchemaAnnotation(schema: $this->schema(configuration: [], slug: 'besluit'), key: self::KEY);

		$this->assertSame(expected: 'x-openregister-demo annotation on schema "besluit"', actual: $annotation->label());
		$this->assertInstanceOf(expected: AnnotationFaults::class, actual: $annotation->faults());
	}//end testTheLabelNamesTheKeyAndTheSchemaSlug()
}//end class
