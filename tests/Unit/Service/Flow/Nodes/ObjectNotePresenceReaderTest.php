<?php

/**
 * ObjectNotePresenceReader reads the notes an object already has, page by page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNotePresenceReader;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteRetirement;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectNotePresenceReaderTest extends TestCase {

	public function testLinkedAndUnlinkedNotesAreSortedIntoTheDedupeRecord(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([
			['id' => 7, 'message' => 'one', 'externalId' => 'ext-1'],
			['id' => 8, 'message' => 'two'],
			['id' => 9, 'message' => 'two', 'externalId' => 5],
		]);
		$reader = new ObjectNotePresenceReader($notes, new ObjectNoteRetirement($notes, false));

		$this->assertSame(
			[
				'ids'      => ['ext-1' => 7],
				'messages' => ['one' => 1, 'two' => 2],
				'unlinked' => [8 => 'two', 9 => 'two'],
				'texts'    => [7 => 'one', 8 => 'two', 9 => 'two'],
			],
			$reader->read('obj-1')
		);
	}

	public function testAFullPageMakesTheReaderAskForTheNextOne(): void {
		$full = [];
		for ($i = 1; $i <= 100; $i++) {
			$full[] = ['id' => $i, 'message' => 'm'.$i];
		}

		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->expects($this->exactly(2))->method('listNotes')->willReturnOnConsecutiveCalls($full, [['id' => 101, 'message' => 'last']]);
		$reader = new ObjectNotePresenceReader($notes, new ObjectNoteRetirement($notes, false));

		$present = $reader->read('obj-1');

		$this->assertCount(101, $present['texts']);
		$this->assertSame('last', $present['texts'][101]);
	}

	public function testAnObjectWithoutNotesGivesAnEmptyRecord(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([]);

		$this->assertSame(
			['ids' => [], 'messages' => [], 'unlinked' => [], 'texts' => []],
			(new ObjectNotePresenceReader($notes, new ObjectNoteRetirement($notes, false)))->read('obj-1')
		);
	}
}
