<?php

/**
 * Unit tests for ShippedConstraints.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint;

use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintComponent;
use OCA\OpenRegister\Service\Shacl\Constraint\ShippedConstraints;
use PHPUnit\Framework\TestCase;

/**
 * The shipped SHACL Core components, in the order the evaluator runs them.
 */
class ShippedConstraintsTest extends TestCase {
	/**
	 * Every shipped component is present once, in its fixed order.
	 *
	 * @return void
	 */
	public function testEveryComponentInItsOrder(): void {
		$iris = array_map(
			static fn (ConstraintComponent $component): string => $component->iri(),
			(new ShippedConstraints())->all()
		);

		$names = array_map(static fn (string $iri): string => substr($iri, (int) strrpos($iri, '#') + 1), $iris);

		$this->assertSame(
			[
				'MinCountConstraintComponent',
				'MaxCountConstraintComponent',
				'ClassConstraintComponent',
				'DatatypeConstraintComponent',
				'NodeKindConstraintComponent',
				'MinExclusiveConstraintComponent',
				'MinInclusiveConstraintComponent',
				'MaxExclusiveConstraintComponent',
				'MaxInclusiveConstraintComponent',
				'MinLengthConstraintComponent',
				'MaxLengthConstraintComponent',
				'PatternConstraintComponent',
				'LanguageInConstraintComponent',
				'UniqueLangConstraintComponent',
			],
			$names
		);
	}//end testEveryComponentInItsOrder()
}//end class
