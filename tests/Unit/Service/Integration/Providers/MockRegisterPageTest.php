<?php

/**
 * Tests for MockRegisterPage: the page size and page a mock-register search is asked for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Integration\Providers\MockRegisterPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MockRegisterPage::class)]
final class MockRegisterPageTest extends TestCase {

	/**
	 * The page keeps the size and page it was asked for, unclamped: the register clamps them.
	 *
	 * @return void
	 */
	public function testItHoldsWhatWasAskedUnclamped(): void {
		$page = new MockRegisterPage(limit: 500, page: 0);

		$this->assertSame(500, $page->limit);
		$this->assertSame(0, $page->page);
	}//end testItHoldsWhatWasAskedUnclamped()
}//end class
