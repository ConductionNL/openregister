<?php

/**
 * Unit tests for ArchiveMemberVisit: the listing, the visitor and the path prefix of one pass over archive members.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\ArchiveMemberVisit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A visit admits only listed paths, walks into listed zips with their path as prefix, and hands members to its visitor.
 */
#[CoversClass(ArchiveMemberVisit::class)]
final class ArchiveMemberVisitTest extends TestCase {

	public function testTheOuterArchiveHasNoPrefixAndANestedZipHasItsPath(): void {
		$visit = new ArchiveMemberVisit(listed: [], visitor: static function (): void {
		});

		$this->assertSame('a/b.txt', $visit->pathOf(name: 'a/b.txt'));
		$inner = $visit->inside(path: 'a/b.zip');
		$this->assertSame('a/b.zip/c.txt', $inner->pathOf(name: 'c.txt'));
		$this->assertSame('a/b.zip/d/c.zip/e.txt', $inner->inside(path: 'a/b.zip/d/c.zip')->pathOf(name: 'e.txt'));
	}//end testTheOuterArchiveHasNoPrefixAndANestedZipHasItsPath()

	public function testOnlyListedPathsAreAdmittedAndOnlyListedZipsAreNested(): void {
		$visit = new ArchiveMemberVisit(
			listed: ['a.txt' => 'text/plain', 'b.zip' => 'application/zip'],
			visitor: static function (): void {
			}
		);

		$this->assertTrue($visit->admits(path: 'a.txt'));
		$this->assertFalse($visit->admits(path: 'c.txt'));
		$this->assertFalse($visit->isNestedZip(path: 'a.txt'));
		$this->assertTrue($visit->isNestedZip(path: 'b.zip'));
		$this->assertFalse($visit->isNestedZip(path: 'c.zip'));
		$this->assertTrue($visit->inside(path: 'b.zip')->admits(path: 'a.txt'), 'The listing carries into a nested zip.');
	}//end testOnlyListedPathsAreAdmittedAndOnlyListedZipsAreNested()

	public function testAMemberIsHandedToTheVisitorWithItsPathAndBytes(): void {
		$seen  = [];
		$visit = new ArchiveMemberVisit(
			listed: [],
			visitor: static function (string $path, string $bytes) use (&$seen): void {
				$seen[] = [$path, $bytes];
			}
		);

		$visit->visit(path: 'a.txt', bytes: 'hallo');
		$visit->inside(path: 'b.zip')->visit(path: 'b.zip/c.txt', bytes: 'wereld');

		$this->assertSame([['a.txt', 'hallo'], ['b.zip/c.txt', 'wereld']], $seen);
	}//end testAMemberIsHandedToTheVisitorWithItsPathAndBytes()
}//end class
