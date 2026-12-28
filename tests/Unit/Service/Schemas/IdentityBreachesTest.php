<?php

/**
 * A capped breach count reads as a lower bound.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-composite-identity/tasks.md#task-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\IdentityBreaches;
use PHPUnit\Framework\TestCase;

final class IdentityBreachesTest extends TestCase {

	public function testAnUncappedCountIsTheNumber(): void {
		$this->assertSame('3', (new IdentityBreaches(count: 3, capped: false))->countText());
	}

	public function testACappedCountIsALowerBound(): void {
		$found = new IdentityBreaches(count: 7, capped: true);

		$this->assertSame('At least 7', $found->countText());
		$this->assertSame(7, $found->count);
		$this->assertTrue($found->capped);
	}
}
