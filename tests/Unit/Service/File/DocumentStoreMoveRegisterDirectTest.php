<?php

/**
 * Direct tests for DocumentStoreMove::moveRegister and DocumentStoreMove::copyRegister.
 *
 * The other move tests reach both through move(); these call them on one register
 * with the target folder in hand, the way a per-register caller would.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\DocumentMove;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\File\DocumentCopyRun;
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\File\DocumentRegisterMove;
use OCA\OpenRegister\Service\File\DocumentMoveTarget;
use OCA\OpenRegister\Service\File\DocumentReferenceMap;
use OCA\OpenRegister\Service\File\DocumentStore;
use OCA\OpenRegister\Service\File\DocumentStoreMove;
use OCA\OpenRegister\Service\File\DocumentStoreMoveGuard;
use OCA\OpenRegister\Service\File\DocumentStoreMoveOptions;
use OCA\OpenRegister\Service\File\DocumentStoreMovePlatform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(DocumentStoreMove::class)]
#[UsesClass(DocumentCopyRun::class)]
#[UsesClass(DocumentMoveOutcome::class)]
#[UsesClass(DocumentStoreMoveOptions::class)]
#[UsesClass(DocumentStoreMovePlatform::class)]
#[UsesClass(DocumentStore::class)]
#[UsesClass(DocumentStoreMoveGuard::class)]
#[UsesClass(DocumentReferenceMap::class)]
#[UsesClass(DocumentMove::class)]
#[UsesClass(Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStreamHash::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveContent::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentMoveTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentCopyInto::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\DocumentColumnRewriter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\DocumentMoveLedger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\DocumentShareCarrier::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\DocumentRegisterMove::class)]
final class DocumentStoreMoveRegisterDirectTest extends TestCase {
	use DocumentStoreMoveFixtureTrait;

	/**
	 * Build the Woo register's tree and the new store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->setUpMove();
	}//end setUp()

	/**
	 * copyRegister copies the register's tree under the target and reports each moved file, and switches nothing.
	 *
	 * @return void
	 */
	public function testCopyRegisterCopiesTheTreeAndSwitchesNothing(): void {
		$outcome = new DocumentMoveOutcome(registerId: 5, name: 'Woo', state: DocumentMoveOutcome::SWITCHED);

		$copy = $this->move()->copyRegister(
			move: new DocumentRegisterMove(register: $this->registers[0], outcome: $outcome),
			target: new DocumentMoveTarget(root: $this->target, keepsVersions: true, options: $this->options())
		);

		$this->assertFalse($outcome->isRefused(), implode("\n", $outcome->refusals));
		$this->assertSame(['moved', 'kinds', 'pairs', 'withoutVersions'], array_keys($copy));
		$this->assertCount(5, $copy['pairs'], 'the register folder, the object folder and its three files');
		$this->assertSame('besluit', $this->bytesOf(node: $this->copyOf(name: 'besluit.pdf')));
		$this->assertSame('inventaris', $this->bytesOf(node: $this->copyOf(name: 'inventaris.csv')));
		$this->assertArrayNotHasKey(DocumentStore::ROOT_KEY, $this->config, 'copying is not switching');
		foreach ($this->rows as $row) {
			$this->assertNotSame(DocumentMove::STATE_SWITCHED, $row->getState());
		}
	}//end testCopyRegisterCopiesTheTreeAndSwitchesNothing()

	/**
	 * A register without a documents folder copies nothing.
	 *
	 * @return void
	 */
	public function testCopyRegisterOfARegisterWithoutDocumentsCopiesNothing(): void {
		$outcome = new DocumentMoveOutcome(registerId: 6, name: 'Leeg');

		$copy = $this->move()->copyRegister(
			move: new DocumentRegisterMove(register: self::register(id: 6, folder: ''), outcome: $outcome),
			target: new DocumentMoveTarget(root: $this->target, keepsVersions: true, options: $this->options())
		);

		$this->assertSame(['moved' => [], 'kinds' => [], 'pairs' => [], 'withoutVersions' => []], $copy);
		$this->assertFalse($this->target->nodeExists('Woo'));
	}//end testCopyRegisterOfARegisterWithoutDocumentsCopiesNothing()

	/**
	 * moveRegister on one register copies, rewrites and switches that register, and lets uploads through again.
	 *
	 * @return void
	 */
	public function testMoveRegisterSwitchesTheOneRegister(): void {
		$outcome = $this->move()->moveRegister(register: $this->registers[0], target: new DocumentMoveTarget(root: $this->target, keepsVersions: true, options: $this->options()));

		$this->assertSame(DocumentMoveOutcome::SWITCHED, $outcome->state, implode("\n", $outcome->refusals));
		$this->assertSame(5, $outcome->registerId);
		$this->assertSame('Woo', $outcome->name);
		$this->assertNotNull($this->copyOf(name: 'bijlage.pdf'));
		$this->assertArrayNotHasKey(DocumentStoreMoveGuard::KEY_PREFIX . '5', $this->config, 'uploads are let through again');
		$this->assertArrayNotHasKey(DocumentStore::ROOT_KEY, $this->config, 'one register never switches the root');
	}//end testMoveRegisterSwitchesTheOneRegister()

	/**
	 * A dry run surveys the register and writes nothing.
	 *
	 * @return void
	 */
	public function testMoveRegisterDryRunWritesNothing(): void {
		$outcome = $this->move()->moveRegister(register: $this->registers[0], target: new DocumentMoveTarget(root: $this->target, keepsVersions: true, options: $this->options(dryRun: true)));

		$this->assertSame(DocumentMoveOutcome::DRY_RUN, $outcome->state);
		$this->assertFalse($this->target->nodeExists('Woo'));
		$this->assertSame([], $this->updates);
	}//end testMoveRegisterDryRunWritesNothing()

	/**
	 * A register without documents says so and is not refused.
	 *
	 * @return void
	 */
	public function testMoveRegisterWithoutDocumentsSaysSo(): void {
		$outcome = $this->move()->moveRegister(register: self::register(id: 6, folder: ''), target: new DocumentMoveTarget(root: $this->target, keepsVersions: true, options: $this->options()));

		$this->assertSame(['The register holds no documents.'], $outcome->notes);
		$this->assertFalse($outcome->isRefused());
	}//end testMoveRegisterWithoutDocumentsSaysSo()
}//end class
