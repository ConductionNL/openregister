<?php

/**
 * A related-row condition reads its operator and value from its comparison.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Service\Query\RelatedRowBoundCondition;
use OCA\OpenRegister\Service\Query\RelatedRowComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelatedRowComparison::class)]
#[CoversClass(RelatedRowBoundCondition::class)]
final class RelatedRowComparisonTest extends TestCase {

	public function testAComparisonKeepsItsOperatorAndValue(): void {
		$comparison = new RelatedRowComparison(operator: 'gte', value: 18);

		$this->assertSame('gte', $comparison->operator);
		$this->assertSame(18, $comparison->value);
	}

	public function testABoundConditionExposesTheComparisonAsItsOwnOperatorAndValue(): void {
		$bound = new RelatedRowBoundCondition(
			left: 'r.age',
			placeholder: 'p0',
			comparison: new RelatedRowComparison(operator: 'in', value: [1, 2]),
			field: 'age'
		);

		$this->assertSame('r.age', $bound->left);
		$this->assertSame('p0', $bound->placeholder);
		$this->assertSame('in', $bound->operator);
		$this->assertSame([1, 2], $bound->value);
		$this->assertSame('age', $bound->field);
	}
}
