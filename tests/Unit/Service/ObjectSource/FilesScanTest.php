<?php

/**
 * FilesScanTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\ObjectSource\FilesScan}, the
 * bounded folder walk the Files object source drives; FilesSourceGoldenTest
 * only reaches it through the source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\FilesScan;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use PHPUnit\Framework\TestCase;

/**
 * The walk hands out folders last-in first-out, collects files and stops at the cap.
 */
final class FilesScanTest extends TestCase {

	/**
	 * The root comes first; visited folders are handed out last-in first-out; files are kept in order.
	 *
	 * @return void
	 */
	public function testWalksFoldersAndCollectsFiles(): void {
		$root = $this->createMock(Folder::class);
		$a    = $this->createMock(Folder::class);
		$b    = $this->createMock(Folder::class);
		$one  = $this->createMock(File::class);
		$two  = $this->createMock(File::class);
		$scan = new FilesScan($root, 100);

		$this->assertSame($root, $scan->next());
		$scan->visit([$one, $a, $b]);
		$this->assertSame($b, $scan->next());
		$scan->visit([$two]);
		$this->assertSame($a, $scan->next());
		$scan->visit([]);
		$this->assertNull($scan->next(), 'nothing pending');
		$this->assertSame([$one, $two], $scan->files());
	}//end testWalksFoldersAndCollectsFiles()

	/**
	 * Every visited child counts toward the cap, and a reached cap hands out no more folders.
	 *
	 * @return void
	 */
	public function testStopsAtTheCap(): void {
		$scan = new FilesScan($this->createMock(Folder::class), 3);

		$scan->next();
		$scan->visit([$this->createMock(Folder::class), $this->createMock(File::class)]);
		$this->assertNotNull($scan->next(), 'two of three scanned');
		$scan->visit([$this->createMock(Folder::class)]);

		$this->assertNull($scan->next(), 'the cap is reached while a folder is still pending');
		$this->assertCount(1, $scan->files());
	}//end testStopsAtTheCap()

	/**
	 * A node that is neither file nor folder is counted but not kept.
	 *
	 * @return void
	 */
	public function testOtherNodesAreSkipped(): void {
		$scan = new FilesScan($this->createMock(Folder::class), 10);
		$scan->next();
		$scan->visit(new \ArrayIterator([$this->createMock(Node::class)]));

		$this->assertSame([], $scan->files());
		$this->assertNull($scan->next());
	}//end testOtherNodesAreSkipped()
}//end class
