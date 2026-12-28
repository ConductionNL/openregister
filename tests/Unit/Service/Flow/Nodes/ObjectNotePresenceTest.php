<?php

/**
 * ObjectNotePresence: what an object's existing notes tell the dedupe.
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
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNotePresence;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteRetirement;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
class ObjectNotePresenceTest extends TestCase {

	public function testNotesWithASourceIdAreKeyedByItAndTheOthersAreOfferedForAdoption(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([
			['id' => 5, 'message' => 'one', 'externalId' => 'ext-1'],
			['id' => 6, 'message' => 'two'],
			['id' => 7, 'message' => 'one', 'externalId' => null],
		]);

		$present = (new ObjectNotePresence($notes, new ObjectNoteRetirement($notes, false)))->read('obj-1');

		$this->assertSame(['ext-1' => 5], $present['ids']);
		$this->assertSame([6 => 'two', 7 => 'one'], $present['unlinked']);
		$this->assertSame(['one' => 2, 'two' => 1], $present['messages']);
		$this->assertSame([5 => 'one', 6 => 'two', 7 => 'one'], $present['texts']);
	}

	public function testAnObjectWithoutNotesGivesEmptyRecords(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturn([]);

		$present = (new ObjectNotePresence($notes, new ObjectNoteRetirement($notes, false)))->read('obj-1');

		$this->assertSame(['ids' => [], 'messages' => [], 'unlinked' => [], 'texts' => []], $present);
	}

	public function testEveryPageIsReadUntilOneComesBackShort(): void {
		$full = [];
		for ($i = 1; $i <= 100; $i++) {
			$full[] = ['id' => $i, 'message' => 'm' . $i, 'externalId' => 'e' . $i];
		}

		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->expects($this->exactly(2))->method('listNotes')->willReturnOnConsecutiveCalls(
			$full,
			[['id' => 101, 'message' => 'last', 'externalId' => 'e101']]
		);

		$present = (new ObjectNotePresence($notes, new ObjectNoteRetirement($notes, false)))->read('obj-1');

		$this->assertCount(101, $present['ids']);
		$this->assertSame(101, $present['ids']['e101']);
	}
}
