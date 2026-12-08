<?php

/**
 * A document store move refuses a target that is no folder path in the account's home, that lies in the current root,
 * or that is a file; a dry run names a password-protected link without touching it; purge without a moved root does nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\File\DocumentStoreMoveOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class DocumentStoreMoveTargetRefusalsTest extends TestCase {
	use DocumentStoreMoveFixtureTrait;

	protected function setUp(): void {
		$this->setUpMove();
	}//end setUp()

	public static function badTargets(): array {
		$outside = 'The target must be a folder path in the openregister account\'s home.';
		$inside  = 'The target must not be the current root or a folder inside it.';

		return [
			'empty' => ['', $outside],
			'only slashes' => [' / ', $outside],
			'climbing out' => ['../elsewhere', $outside],
			'climbing out halfway' => ['New store/../../etc', $outside],
			'the current root' => ['Open Registers', $inside],
			'inside the current root' => ['/Open Registers/Woo/', $inside],
		];
	}//end badTargets()

	#[DataProvider('badTargets')]
	public function testATargetOutsideTheHomeOrInsideTheRootIsRefused(string $target, string $message): void {
		try {
			$this->move()->move(options: new DocumentStoreMoveOptions(target: $target));
			$this->fail('target "' . $target . '" was accepted');
		} catch (RuntimeException $refused) {
			$this->assertSame($message, $refused->getMessage());
		}

		$this->assertSame([], $this->rows, 'Nothing is copied.');
	}//end testATargetOutsideTheHomeOrInsideTheRootIsRefused()

	public function testARootWithASimilarNameIsNotInsideIt(): void {
		$this->target = $this->fakeFolder(id: 4, path: '/openregister/files/Open Registers 2', storageId: 'local::/mnt/store/');
		$this->home   = $this->fakeFolder(id: 1, path: '/openregister/files', children: [$this->root, $this->target]);

		$result = $this->move()->move(options: new DocumentStoreMoveOptions(target: 'Open Registers 2', dryRun: true));

		$this->assertSame(DocumentMoveOutcome::DRY_RUN, $result['outcomes'][0]->state);
	}//end testARootWithASimilarNameIsNotInsideIt()

	public function testAFileIsNotATarget(): void {
		$notes      = $this->fakeFile(id: 6, path: '/openregister/files/notes.txt', bytes: 'x', storageId: 'local::/mnt/store/');
		$this->home = $this->fakeFolder(id: 1, path: '/openregister/files', children: [$this->root, $this->target, $notes]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The target "notes.txt" is not a folder.');

		$this->move()->move(options: new DocumentStoreMoveOptions(target: 'notes.txt'));
	}//end testAFileIsNotATarget()

	public function testADryRunNamesAPasswordProtectedLinkAndCountsEveryShare(): void {
		$this->sharesByNode = [
			$this->linkShare(nodeId: 101, token: 'open0001'),
			$this->linkShare(nodeId: 102, token: 'secret01', password: 'hashed'),
		];
		$this->shareManager->expects($this->never())->method('createShare');
		$this->shareManager->expects($this->never())->method('deleteShare');

		$outcome = $this->move()->move(options: $this->options(dryRun: true))['outcomes'][0];

		$this->assertSame(2, $outcome->shares);
		$this->assertSame(
			['/openregister/files/Open Registers/Woo/obj-1/bijlage.pdf: published through a password-protected link.'],
			$outcome->refusals
		);
		$this->assertSame([], $this->rows, 'A dry run copies nothing.');
	}//end testADryRunNamesAPasswordProtectedLinkAndCountsEveryShare()

	public function testPurgeWithoutAMovedRootDeletesNothing(): void {
		$this->assertSame(['deleted' => false, 'path' => null, 'unmapped' => []], $this->move()->purge());
		$this->assertSame([], $this->deleted);
	}//end testPurgeWithoutAMovedRootDeletesNothing()
}//end class
