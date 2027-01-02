<?php

/**
 * Removing an extraction folder: everything in it goes, a link is not followed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Config\ExtractedTreeRemoval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExtractedTreeRemoval::class)]
final class ExtractedTreeRemovalTest extends TestCase {

	public function testItRemovesTheFolderWithItsFilesAndSubfolders(): void {
		$dir = sys_get_temp_dir().'/or-tree-'.bin2hex(random_bytes(6));
		mkdir($dir.'/repo/lib', 0700, true);
		file_put_contents($dir.'/repo/README.md', 'readme');
		file_put_contents($dir.'/repo/lib/a.php', '<?php');

		(new ExtractedTreeRemoval())->remove(dir: $dir);

		$this->assertDirectoryDoesNotExist($dir);
	}

	public function testALinkIsRemovedWithoutTouchingWhatItPointsAt(): void {
		$outside = sys_get_temp_dir().'/or-outside-'.bin2hex(random_bytes(6));
		mkdir($outside, 0700);
		file_put_contents($outside.'/keep.txt', 'keep');
		$dir = sys_get_temp_dir().'/or-tree-'.bin2hex(random_bytes(6));
		mkdir($dir, 0700);
		symlink($outside, $dir.'/link');

		try {
			(new ExtractedTreeRemoval())->remove(dir: $dir);

			$this->assertDirectoryDoesNotExist($dir);
			$this->assertFileExists($outside.'/keep.txt');
		} finally {
			@unlink($outside.'/keep.txt');
			@rmdir($outside);
		}
	}

	public function testAMissingOrNoFolderIsNothingToDo(): void {
		$removal = new ExtractedTreeRemoval();
		$removal->remove(dir: null);
		$removal->remove(dir: sys_get_temp_dir().'/or-never-'.bin2hex(random_bytes(6)));

		$this->assertTrue(true, 'neither call throws');
	}
}
