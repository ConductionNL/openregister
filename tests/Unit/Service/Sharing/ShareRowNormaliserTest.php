<?php

/**
 * ShareRowNormaliser: an IShare becomes the "Shares" leaf row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Sharing\ShareRowNormaliser;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShareRowNormaliser::class)]
class ShareRowNormaliserTest extends TestCase {

	/**
	 * A share with a node, recipient, password and dates.
	 *
	 * @param string|null $password The share's password
	 *
	 * @return IShare
	 */
	private function share(?string $password): IShare {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn(7);
		$node->method('getName')->willReturn('report.pdf');

		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn('42');
		$share->method('getShareType')->willReturn(IShare::TYPE_USER);
		$share->method('getSharedWith')->willReturn('bob');
		$share->method('getSharedWithDisplayName')->willReturn('Bob B.');
		$share->method('getPermissions')->willReturn(19);
		$share->method('getPassword')->willReturn($password);
		$share->method('getExpirationDate')->willReturn(new DateTimeImmutable('2027-02-01T00:00:00+00:00'));
		$share->method('getShareTime')->willReturn(new DateTimeImmutable('2027-01-01T12:00:00+00:00'));
		$share->method('getSharedBy')->willReturn('alice');
		$share->method('getNode')->willReturn($node);
		return $share;
	}//end share()

	/**
	 * Every field of the row comes from the share; canRevoke follows the sharer.
	 *
	 * @return void
	 */
	public function testNormalisesEveryField(): void {
		$row = (new ShareRowNormaliser())->normalise(share: $this->share(password: 'secret'), userId: 'alice');

		$this->assertSame(
			[
				'shareId' => '42',
				'shareType' => IShare::TYPE_USER,
				'shareWith' => 'bob',
				'shareWithDisplayName' => 'Bob B.',
				'permissions' => 19,
				'passwordProtected' => true,
				'expiration' => '2027-02-01T00:00:00+00:00',
				'createdAt' => '2027-01-01T12:00:00+00:00',
				'fileId' => 7,
				'fileName' => 'report.pdf',
				'canRevoke' => true,
			],
			$row
		);
	}//end testNormalisesEveryField()

	/**
	 * Another user may not revoke, and an empty password is not a protection.
	 *
	 * @return void
	 */
	public function testOtherUserAndEmptyPassword(): void {
		$row = (new ShareRowNormaliser())->normalise(share: $this->share(password: ''), userId: 'carol');

		$this->assertFalse($row['canRevoke']);
		$this->assertFalse($row['passwordProtected']);
	}//end testOtherUserAndEmptyPassword()

	/**
	 * Missing dates and display name fall back to null and the recipient.
	 *
	 * @return void
	 */
	public function testMissingDatesAndDisplayName(): void {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn(1);
		$node->method('getName')->willReturn('a.txt');
		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn('1');
		$share->method('getSharedWith')->willReturn('dave');
		$share->method('getSharedWithDisplayName')->willReturn(null);
		$share->method('getExpirationDate')->willReturn(null);
		$share->method('getNode')->willReturn($node);

		$row = (new ShareRowNormaliser())->normalise(share: $share, userId: 'x');

		$this->assertSame('dave', $row['shareWithDisplayName']);
		$this->assertNull($row['expiration']);
		$this->assertNull($row['createdAt']);
	}//end testMissingDatesAndDisplayName()

	/**
	 * A share whose node is gone gives no row.
	 *
	 * @return void
	 */
	public function testShareWithoutNodeGivesNull(): void {
		$share = $this->share(password: null);
		$gone  = $this->createMock(IShare::class);
		$gone->method('getId')->willReturn('9');
		$gone->method('getNode')->willThrowException(new NotFoundException('gone'));

		$this->assertNull((new ShareRowNormaliser())->normalise(share: $gone, userId: 'alice'));
		$this->assertNotNull((new ShareRowNormaliser())->normalise(share: $share, userId: 'alice'));
	}//end testShareWithoutNodeGivesNull()
}//end class
