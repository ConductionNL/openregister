<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Oas\OasRbacAnnotator;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\AggregateVisibility;
use PHPUnit\Framework\TestCase;

/**
 * OasRbacAnnotator::shapeVisibility called directly: the answer it hands out asks
 * the annotator's own property RBAC, and without one a guarded field stays hidden.
 *
 * @spec openspec/specs/oas-generation/spec.md
 */
class OasRbacAnnotatorShapeVisibilityDirectTest extends TestCase {

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'naam' => ['type' => 'string'],
			'bsn'  => ['type' => 'string', 'authorization' => ['read' => [['group' => 'privacy']]]],
		]);
		return $schema;
	}//end schema()

	public function testItAsksTheAnnotatorsPropertyRbac(): void {
		$rbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$rbac->expects($this->once())->method('couldReadProperty')
			->with($this->isInstanceOf(Schema::class), 'bsn')
			->willReturn(true);

		$visibility = (new OasRbacAnnotator($this->createMock(RegisterMapperInterface::class), null, $rbac))->shapeVisibility();

		$this->assertInstanceOf(AggregateVisibility::class, $visibility);
		$this->assertTrue($visibility->mayReadOnSomeRow($this->schema(), 'bsn'));
		$this->assertTrue($visibility->mayReadOnSomeRow($this->schema(), 'naam'));
	}//end testItAsksTheAnnotatorsPropertyRbac()

	public function testARefusingRbacHidesTheGuardedField(): void {
		$rbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$rbac->method('couldReadProperty')->willReturn(false);

		$visibility = (new OasRbacAnnotator($this->createMock(RegisterMapperInterface::class), null, $rbac))->shapeVisibility();

		$this->assertFalse($visibility->mayReadOnSomeRow($this->schema(), 'bsn'));
	}//end testARefusingRbacHidesTheGuardedField()

	public function testWithoutAPropertyRbacAGuardedFieldStaysHidden(): void {
		$visibility = (new OasRbacAnnotator($this->createMock(RegisterMapperInterface::class)))->shapeVisibility();

		$this->assertFalse($visibility->mayReadOnSomeRow($this->schema(), 'bsn'));
		$this->assertTrue($visibility->mayReadOnSomeRow($this->schema(), 'naam'));
	}//end testWithoutAPropertyRbacAGuardedFieldStaysHidden()
}//end class
