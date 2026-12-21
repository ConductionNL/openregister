<?php

/**
 * Every note on an object is named a page at a time before the notes go.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\NoteIdSweep;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Files\Service\NoteIdSweep
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
final class NoteIdSweepTest extends TestCase {

	/**
	 * A full page reads the next one; a short page ends the sweep.
	 *
	 * @return void
	 */
	public function testAFullPageReadsTheNext(): void {
		$comments = [];
		for ($id = 1; $id <= 103; $id++) {
			$comment = $this->createMock(IComment::class);
			$comment->method('getId')->willReturn((string) $id);
			$comments[] = $comment;
		}

		$manager = $this->createMock(ICommentsManager::class);
		$manager->expects($this->exactly(2))->method('getForObject')->willReturnCallback(
			static fn (string $type, string $uuid, int $limit, int $offset): array => array_slice($comments, $offset, $limit)
		);

		$ids = (new NoteIdSweep(commentsManager: $manager))->idsFor(objectUuid: 'obj-1');

		$this->assertSame(range(1, 103), $ids);
	}//end testAFullPageReadsTheNext()
}//end class
