<?php

/**
 * ArchiveLevel: the archive a member is read from, and the level of a zip nested in it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\ArchiveBounds;
use OCA\OpenRegister\Service\File\ArchiveLevel;
use OCA\OpenRegister\Service\File\ArchiveListing;
use OCA\OpenRegister\Service\File\ArchiveWalk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ArchiveLevel::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ArchiveBounds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ArchiveWalk::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ArchiveListing::class)]
class ArchiveLevelTest extends TestCase {

	/**
	 * The outer archive sits at depth 1 under no prefix.
	 *
	 * @return void
	 */
	public function testTheOuterArchiveIsDepthOneWithoutPrefix(): void {
		$walk  = new ArchiveWalk(bounds: new ArchiveBounds(), listing: new ArchiveListing());
		$level = new ArchiveLevel(zip: new ZipArchive(), walk: $walk);

		$this->assertSame('', $level->prefix);
		$this->assertSame(1, $level->depth);
		$this->assertSame($walk, $level->walk);
	}//end testTheOuterArchiveIsDepthOneWithoutPrefix()

	/**
	 * A nested zip is one deeper, listed under its member path, and shares the walk.
	 *
	 * @return void
	 */
	public function testANestedLevelIsOneDeeperUnderTheMemberPathAndSharesTheWalk(): void {
		$walk  = new ArchiveWalk(bounds: new ArchiveBounds(), listing: new ArchiveListing());
		$outer = new ArchiveLevel(zip: new ZipArchive(), walk: $walk, prefix: 'a.zip/', depth: 2);
		$zip   = new ZipArchive();
		$inner = $outer->inner(zip: $zip, path: 'a.zip/b.zip');

		$this->assertSame('a.zip/b.zip/', $inner->prefix);
		$this->assertSame(3, $inner->depth);
		$this->assertSame($walk, $inner->walk);
		$this->assertSame($zip, $inner->zip);
	}//end testANestedLevelIsOneDeeperUnderTheMemberPathAndSharesTheWalk()
}//end class
