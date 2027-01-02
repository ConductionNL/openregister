<?php

/**
 * A related-row filter reads its direction, list flag and register from its link.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelatedRowLink::class)]
#[CoversClass(RelatedRowFilter::class)]
final class RelatedRowLinkTest extends TestCase {

	public function testWithoutALinkAFilterIsInverseOneValueInTheQueriedRegister(): void {
		$filter = new RelatedRowFilter(schema: 'persoon', foreignKey: 'zaak', conditions: []);

		$this->assertSame(RelatedRowFilter::DIRECTION_INVERSE, $filter->direction);
		$this->assertFalse($filter->throughList);
		$this->assertNull($filter->register);
	}

	public function testAFilterExposesItsLinkAsItsOwnFields(): void {
		$filter = new RelatedRowFilter(
			schema: 'persoon',
			foreignKey: 'aanvragers',
			conditions: [['field' => 'naam', 'operator' => 'eq', 'value' => 'Jan']],
			link: new RelatedRowLink(direction: RelatedRowFilter::DIRECTION_FORWARD, throughList: true, register: 'brp')
		);

		$this->assertSame('persoon', $filter->schema);
		$this->assertSame('aanvragers', $filter->foreignKey);
		$this->assertSame(RelatedRowFilter::DIRECTION_FORWARD, $filter->direction);
		$this->assertTrue($filter->throughList);
		$this->assertSame('brp', $filter->register);
	}
}
