<?php

/**
 * Direct tests for DocumentStoreMove::switchRoot: the root only switches when every register with a folder
 * has switched, the old root is renamed out of the way with a free name, and the new root is stored trimmed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\DocumentStore;
use OCA\OpenRegister\Service\File\DocumentStoreMove;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\File\DocumentStoreMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMovePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveContent::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveRecords::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentColumnRewriter::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentMoveLedger::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentShareCarrier::class)]
final class DocumentStoreMoveSwitchRootTest extends TestCase {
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
	 * A register whose folder has not switched keeps the root where it is.
	 *
	 * @return void
	 */
	public function testAnUnswitchedRegisterKeepsTheRoot(): void {
		$this->assertFalse($this->move()->switchRoot('New store'));
		$this->assertArrayNotHasKey(DocumentStore::ROOT_KEY, $this->config);
		$this->assertArrayNotHasKey(DocumentStoreMove::MOVED_FROM_KEY, $this->config);
		$this->assertSame([], $this->movedTo);
	}

	/**
	 * Registers without a numeric folder (a digit prefix is not enough), whose folder is gone, or whose folder
	 * id names a file, do not hold the switch back; the new root
	 * is stored without surrounding slashes and the old root is renamed with today's date.
	 *
	 * @return void
	 */
	public function testRegistersWithoutAFolderDoNotHoldTheSwitch(): void {
		$this->registers = [self::register(5, ''), self::register(6, '10x'), self::register(7, '999'), self::register(8, '101')];

		$this->assertTrue($this->move()->switchRoot(' /New store/ '));

		$renamed = 'Open Registers (moved '.date('Y-m-d').')';
		$this->assertSame('New store', $this->config[DocumentStore::ROOT_KEY]);
		$this->assertSame(['/openregister/files/Open Registers' => '/openregister/files/'.$renamed], $this->movedTo);
		$this->assertSame($renamed, $this->config[DocumentStoreMove::MOVED_FROM_KEY]);
	}

	/**
	 * When only the dated name is taken, the old root gets number 2.
	 *
	 * @return void
	 */
	public function testATakenNameGetsNumberTwo(): void {
		$this->registers = [];
		$dated = 'Open Registers (moved '.date('Y-m-d').')';
		$this->state[1]['children'] = array_merge($this->state[1]['children'], [$this->fakeFolder(id: 30, path: '/openregister/files/'.$dated)]);

		$this->assertTrue($this->move()->switchRoot('New store'));
		$this->assertSame($dated.' 2', $this->config[DocumentStoreMove::MOVED_FROM_KEY]);
	}

	/**
	 * When the dated name and number 2 are taken, the next free numbered name is used.
	 *
	 * @return void
	 */
	public function testATakenNameGetsTheNextNumber(): void {
		$this->registers = [];
		$dated = 'Open Registers (moved '.date('Y-m-d').')';
		$this->state[1]['children'] = array_merge(
			$this->state[1]['children'],
			[$this->fakeFolder(id: 30, path: '/openregister/files/'.$dated), $this->fakeFolder(id: 31, path: '/openregister/files/'.$dated.' 2')]
		);

		$this->assertTrue($this->move()->switchRoot('New store'));
		$this->assertSame($dated.' 3', $this->config[DocumentStoreMove::MOVED_FROM_KEY]);
		$this->assertSame(['/openregister/files/Open Registers' => '/openregister/files/'.$dated.' 3'], $this->movedTo);
	}

	/**
	 * A root inside a parent folder is renamed beside itself, with the free name looked up in that parent.
	 *
	 * @return void
	 */
	public function testANestedRootIsRenamedInItsOwnParent(): void {
		$this->registers = [];
		$dated = 'Open Registers (moved '.date('Y-m-d').')';
		$archive = $this->fakeFolder(
			id: 40,
			path: '/openregister/files/Archive',
			children: [$this->fakeFolder(id: 41, path: '/openregister/files/Archive/Open Registers'), $this->fakeFolder(id: 42, path: '/openregister/files/Archive/'.$dated)]
		);
		$this->state[1]['children'] = array_merge($this->state[1]['children'], [$archive]);
		$this->config[DocumentStore::ROOT_KEY] = 'Archive/Open Registers';

		$this->assertTrue($this->move()->switchRoot('New store'));
		$this->assertSame('Archive/'.$dated.' 2', $this->config[DocumentStoreMove::MOVED_FROM_KEY]);
		$this->assertSame(['/openregister/files/Archive/Open Registers' => '/openregister/files/Archive/'.$dated.' 2'], $this->movedTo);
	}
}
