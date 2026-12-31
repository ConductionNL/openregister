<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\DbalIdShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An id part that is not an integer cannot name a row by an integer column (#2157).
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\DbalIdShape::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class DbalIdShapeTest extends TestCase {

	/**
	 * A schema with an integer `id`, a string `code` and an undescribed column.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(['id' => ['type' => 'integer'], 'code' => ['type' => 'string']]);

		return $schema;
	}//end schema()

	public function testIntegerIdsFit(): void {
		$shape = new DbalIdShape();

		$this->assertTrue($shape->fits(schema: $this->schema(), pairs: [['id', '42']]));
		$this->assertTrue($shape->fits(schema: $this->schema(), pairs: [['id', '-7']]));
	}//end testIntegerIdsFit()

	public function testASlugOrADecimalDoesNotFitAnIntegerColumn(): void {
		$shape = new DbalIdShape();

		$this->assertFalse($shape->fits(schema: $this->schema(), pairs: [['id', 'public_sector']]));
		$this->assertFalse($shape->fits(schema: $this->schema(), pairs: [['id', '4.2']]));
		$this->assertFalse($shape->fits(schema: $this->schema(), pairs: [['id', '']]));
	}//end testASlugOrADecimalDoesNotFitAnIntegerColumn()

	public function testStringAndUndescribedColumnsAcceptAnything(): void {
		$shape = new DbalIdShape();

		$this->assertTrue($shape->fits(schema: $this->schema(), pairs: [['code', 'public_sector']]));
		$this->assertTrue($shape->fits(schema: $this->schema(), pairs: [['legacy_key', 'abc']]));
	}//end testStringAndUndescribedColumnsAcceptAnything()

	public function testACompositeIdFitsOnlyWhenEveryIntegerPartDoes(): void {
		$shape = new DbalIdShape();

		$this->assertTrue($shape->fits(schema: $this->schema(), pairs: [['id', '3'], ['code', 'x']]));
		$this->assertFalse($shape->fits(schema: $this->schema(), pairs: [['code', 'x'], ['id', 'three']]));
	}//end testACompositeIdFitsOnlyWhenEveryIntegerPartDoes()
}//end class
