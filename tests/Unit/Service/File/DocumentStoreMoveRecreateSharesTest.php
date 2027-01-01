<?php

/**
 * Direct tests for DocumentStoreMove::recreateShares: a password link refuses the whole batch before any
 * share is touched, a share that cannot be recreated is refused by path while the rest go ahead, and a user
 * share is recreated without the link-token step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\File\DocumentStoreMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentMoveOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMovePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveContent::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveRecords::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentColumnRewriter::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentMoveLedger::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentShareCarrier::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class DocumentStoreMoveRecreateSharesTest extends TestCase {
	use DocumentStoreMoveFixtureTrait;

	/**
	 * The shared move fixture.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->setUpMove();
	}

	/**
	 * One password-protected link refuses the batch: no share is created or deleted, no tags are copied,
	 * and nothing is counted.
	 *
	 * @return void
	 */
	public function testAPasswordLinkRefusesBeforeTouchingAnyShare(): void {
		$this->sharesByNode = [$this->linkShare(101, 'open0001'), $this->linkShare(102, 'secret01', 'hashed')];
		$this->shareManager->expects($this->never())->method('createShare');
		$this->shareManager->expects($this->never())->method('deleteShare');
		$this->tags->expects($this->never())->method('getTagIdsForObjects');
		$outcome = new DocumentMoveOutcome(5, 'Woo');

		$created = $this->move()->recreateShares($this->pairs(), $outcome);

		$this->assertSame(0, $created);
		$this->assertSame(
			['/openregister/files/Open Registers/Woo/obj-1/bijlage.pdf: published through a password-protected link, whose password cannot be carried over.'],
			$outcome->refusals
		);
	}

	/**
	 * A share whose recreation fails is refused with its path and the reason; the others are still
	 * recreated, counted, and every pair's tags are copied.
	 *
	 * @return void
	 */
	public function testAFailedShareIsRefusedAndTheRestGoAhead(): void {
		$first  = $this->userShare(101);
		$second = $this->userShare(102);
		$this->sharesByNode = [$first, $second];
		$this->shareManager->method('newShare')->willReturnCallback(fn () => $this->createMock(IShare::class));
		$calls = 0;
		$this->shareManager->method('createShare')->willReturnCallback(
			function (IShare $share) use (&$calls): IShare {
				$calls++;
				if ($calls === 1) {
					throw new RuntimeException('quota');
				}

				return $share;
			}
		);
		$this->shareManager->expects($this->once())->method('deleteShare')->with($second);
		$this->shareManager->expects($this->never())->method('updateShare');
		$tagged = [];
		$this->tags->method('getTagIdsForObjects')->willReturnCallback(
			function (array $ids) use (&$tagged): array {
				$tagged[] = $ids[0];
				return [];
			}
		);
		$outcome = new DocumentMoveOutcome(5, 'Woo');

		$created = $this->move()->recreateShares($this->pairs(), $outcome);

		$this->assertSame(1, $created);
		$this->assertSame(
			['/openregister/files/Open Registers/Woo/obj-1/besluit.pdf: the share could not be recreated: quota'],
			$outcome->refusals
		);
		$this->assertSame(['101', '102'], $tagged);
	}

	/**
	 * A user share carries its recipient and settings onto the new node, and the old share is deleted.
	 *
	 * @return void
	 */
	public function testAUserShareIsRecreatedOnTheNewNode(): void {
		$old = $this->userShare(101);
		$this->sharesByNode = [$old];
		$new = $this->createMock(IShare::class);
		$new->expects($this->once())->method('setNode')->with($this->nodes[201]);
		$new->expects($this->once())->method('setShareType')->with(IShare::TYPE_USER);
		$new->expects($this->once())->method('setSharedWith')->with('jan');
		$new->expects($this->once())->method('setPermissions')->with(19);
		$new->expects($this->never())->method('setToken');
		$this->shareManager->method('newShare')->willReturn($new);
		$this->shareManager->expects($this->once())->method('createShare')->with($new)->willReturn($new);
		$this->shareManager->expects($this->once())->method('deleteShare')->with($old);
		$outcome = new DocumentMoveOutcome(5, 'Woo');

		$this->assertSame(1, $this->move()->recreateShares([[$this->nodes[101], $this->nodes[201]]], $outcome));
		$this->assertSame([], $outcome->refusals);
	}

	/**
	 * Old/new pairs for besluit.pdf and bijlage.pdf onto copies 201 and 202.
	 *
	 * @return array<int, array{0: mixed, 1: mixed}>
	 */
	private function pairs(): array {
		$this->fakeFile(id: 201, path: '/openregister/files/New store/besluit.pdf', bytes: 'besluit');
		$this->fakeFile(id: 202, path: '/openregister/files/New store/bijlage.pdf', bytes: 'bijlage');

		return [[$this->nodes[101], $this->nodes[201]], [$this->nodes[102], $this->nodes[202]]];
	}

	/**
	 * A user share of the node with jan.
	 *
	 * @param int $nodeId The shared node.
	 *
	 * @return IShare
	 */
	private function userShare(int $nodeId): IShare {
		if (isset($this->nodes[201]) === false) {
			$this->fakeFile(id: 201, path: '/openregister/files/New store/besluit.pdf', bytes: 'besluit');
		}

		$share = $this->createMock(IShare::class);
		$share->method('getShareType')->willReturn(IShare::TYPE_USER);
		$share->method('getNode')->willReturn($this->nodes[$nodeId]);
		$share->method('getSharedWith')->willReturn('jan');
		$share->method('getPermissions')->willReturn(19);
		$share->method('getSharedBy')->willReturn('openregister');
		$share->method('getShareOwner')->willReturn('openregister');
		$share->method('getLabel')->willReturn('');
		$share->method('getNote')->willReturn('');

		return $share;
	}
}
