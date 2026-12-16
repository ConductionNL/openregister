<?php

declare(strict_types=1);

/**
 * The reference-filter operand check over a filtered array that names no target schema.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration;
use OCA\OpenRegister\Service\Schemas\ReferenceFilterOperandGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A filtered array property that names no target schema leaves the far side unchecked.
 */
#[CoversClass(ReferenceFilterOperandGuard::class)]
#[UsesClass(ReferenceFilterDeclaration::class)]
final class ReferenceFilterOperandGuardNoTargetTest extends TestCase {

	public function testAnArrayWithoutATargetIsNotResolvedAndItsFieldIsNotChecked(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');

		(new ReferenceFilterOperandGuard(schemaMapper: $schemas))->assertProperties(
			properties: [
				'municipality' => ['type' => 'string'],
				'cases' => [
					'type' => 'array',
					'x-openregister-reference-filter' => [['field' => 'anything-at-all', 'op' => 'eq', 'from' => 'municipality']],
				],
			]
		);

		$this->addToAssertionCount(1);
	}//end testAnArrayWithoutATargetIsNotResolvedAndItsFieldIsNotChecked()
}//end class
