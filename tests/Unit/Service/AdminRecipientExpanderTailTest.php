<?php

/**
 * Tail tests for AdminRecipientExpander: an instance without an admin group.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-report-can-go-to-all-administrators
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\AdminRecipientExpander;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The admins token adds nobody when the admin group does not exist.
 */
#[CoversClass(AdminRecipientExpander::class)]
final class AdminRecipientExpanderTailTest extends TestCase {

	/**
	 * Without an admin group only the configured addresses remain, with no note.
	 *
	 * @return void
	 */
	public function testAMissingAdminGroupAddsNobody(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->once())->method('get')->with('admin')->willReturn(null);

		$this->assertSame(
			['recipients' => ['ops@example.org' => 'ops@example.org'], 'notes' => []],
			(new AdminRecipientExpander($groups))->expand(['ops@example.org', AdminRecipientExpander::TOKEN], 10)
		);
	}//end testAMissingAdminGroupAddsNobody()
}//end class
