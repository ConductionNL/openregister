<?php

/**
 * Tail tests for EmailLinkMessageIdBackfill: nothing to backfill.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/integration-email/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use OCA\OpenRegister\Db\EmailLink\EmailLinkMessageIdsInterface;
use OCA\OpenRegister\Notifications\Service\EmailLinkMessageIdBackfill;
use OCA\OpenRegister\Service\MailTableQueries;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An empty first page reads and records nothing, and queries no Mail table.
 */
#[CoversClass(EmailLinkMessageIdBackfill::class)]
#[UsesClass(MailTableQueries::class)]
final class EmailLinkMessageIdBackfillTailTest extends TestCase {

	/**
	 * With no links lacking an id, the run tallies zero and never builds a query.
	 *
	 * @return void
	 */
	public function testAnEmptyPageRecordsNothing(): void {
		$links = $this->createMock(EmailLinkMessageIdsInterface::class);
		$links->expects($this->once())->method('findWithoutRfcMessageId')->with(0, EmailLinkMessageIdBackfill::PAGE_SIZE)->willReturn([]);
		$links->expects($this->never())->method('recordRfcMessageId');
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturn(true);
		$db->expects($this->never())->method('getQueryBuilder');

		$this->assertSame(['read' => 0, 'recorded' => 0], (new EmailLinkMessageIdBackfill(links: $links, db: $db))->run());
	}//end testAnEmptyPageRecordsNothing()
}//end class
