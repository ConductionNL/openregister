<?php

/**
 * Tests for PendingReviewEntries: a destruction list's entries and its status.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Archival\PendingReviewEntries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PendingReviewEntries::class)]
final class PendingReviewEntriesTest extends TestCase {

	/**
	 * The value keeps the entries in list order and the status as given.
	 *
	 * @return void
	 */
	public function testItHoldsTheEntriesInOrderAndTheStatus(): void {
		$list = new PendingReviewEntries(entries: [['uuid' => 'e2'], ['uuid' => 'e1']], status: 'in_review');

		$this->assertSame([['uuid' => 'e2'], ['uuid' => 'e1']], $list->entries);
		$this->assertSame('in_review', $list->status);
	}//end testItHoldsTheEntriesInOrderAndTheStatus()
}//end class
