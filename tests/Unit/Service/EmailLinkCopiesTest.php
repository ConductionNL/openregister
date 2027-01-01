<?php

/**
 * EmailLinkCopiesTest: which stored copy a link moves to, and when a link without one stays.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Service\EmailLinkCopies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The stored copies of one reconcile pass.
 */
#[CoversClass(EmailLinkCopies::class)]
#[UsesClass(EmailLink::class)]
final class EmailLinkCopiesTest extends TestCase {

	private function link(int $mailMessageId, ?string $rfcMessageId, string $objectUuid = 'obj-1', string $uid = '1'): EmailLink {
		$link = new EmailLink();
		$link->setObjectUuid($objectUuid);
		$link->setMailAccountId(3);
		$link->setMailMessageId($mailMessageId);
		$link->setMailMessageUid($uid);
		$link->setRfcMessageId($rfcMessageId);
		return $link;
	}

	private function row(int $id, string $uid, string $messageId): array {
		return ['id' => $id, 'uid' => $uid, 'message_id' => $messageId];
	}

	public function testALinkMovesToTheOldestCopyOfItsMail(): void {
		$copies = new EmailLinkCopies(rows: [$this->row(11, '7', '<a@x>'), $this->row(12, '8', '<a@x>')], expungedId: 0);

		$this->assertSame(['id' => 11, 'uid' => '7'], $copies->claimFor(link: $this->link(10, '<a@x>')));
	}

	public function testTheExpungedMessageIsNeverACopy(): void {
		$copies = new EmailLinkCopies(rows: [$this->row(11, '7', '<a@x>'), $this->row(12, '8', '<a@x>')], expungedId: 11);

		$this->assertSame(['id' => 12, 'uid' => '8'], $copies->claimFor(link: $this->link(11, '<a@x>')));
	}

	public function testALinkWithoutAStoredCopyGetsNone(): void {
		$copies = new EmailLinkCopies(rows: [$this->row(11, '7', '<a@x>')], expungedId: 0);

		$this->assertNull($copies->claimFor(link: $this->link(10, '<other@x>')));
	}

	public function testACopyAnotherLinkOfTheObjectAlreadyNamesIsRefused(): void {
		$copies = new EmailLinkCopies(rows: [$this->row(11, '7', '<a@x>')], expungedId: 0);
		$copies->reserve(links: [$this->link(11, '<a@x>', 'obj-1', '7')]);

		$this->assertNull($copies->claimFor(link: $this->link(10, '<a@x>', 'obj-1')));
		$this->assertSame(['id' => 11, 'uid' => '7'], $copies->claimFor(link: $this->link(10, '<a@x>', 'obj-2')));
	}

	public function testACopyIsHandedToOneLinkOfAnObjectOnly(): void {
		$copies = new EmailLinkCopies(rows: [$this->row(11, '7', '<a@x>')], expungedId: 0);

		$this->assertNotNull($copies->claimFor(link: $this->link(9, '<a@x>')));
		$this->assertNull($copies->claimFor(link: $this->link(10, '<a@x>')));
	}

	public function testALinkWithoutACopyStaysWhenNothingIsExpunged(): void {
		$copies = new EmailLinkCopies(rows: [], expungedId: 0);

		$this->assertTrue($copies->keepsWithoutCopy(link: $this->link(10, '<a@x>')));
	}

	public function testALinkWithoutACopyStaysWhenAnotherMessageIsExpunged(): void {
		$copies = new EmailLinkCopies(rows: [], expungedId: 99);

		$this->assertTrue($copies->keepsWithoutCopy(link: $this->link(10, '<a@x>')));
	}

	public function testTheExpungedMessagesOwnLinkWithoutACopyGoes(): void {
		$copies = new EmailLinkCopies(rows: [$this->row(10, '1', '<a@x>')], expungedId: 10);

		$this->assertFalse($copies->keepsWithoutCopy(link: $this->link(10, '<a@x>')));
	}

	public function testALinkWithACopyIsNotKeptWithoutOne(): void {
		$copies = new EmailLinkCopies(rows: [$this->row(11, '7', '<a@x>')], expungedId: 0);

		$this->assertFalse($copies->keepsWithoutCopy(link: $this->link(10, '<a@x>')));
	}
}//end class
