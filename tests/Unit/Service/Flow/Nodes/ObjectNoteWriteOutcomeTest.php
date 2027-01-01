<?php

/**
 * ObjectNoteWriteOutcome unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteWriteOutcome;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-dry-run-reports-what-a-note-step-would-do-req-syn-011
 */
class ObjectNoteWriteOutcomeTest extends TestCase {

	/**
	 * Each note outcome maps to the engine outcome the run counts.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function outcomeProvider(): array {
		return [
			'created'   => ['created', FlowWriteOutcomes::CREATED],
			'updated'   => ['updated', FlowWriteOutcomes::UPDATED],
			'adopted'   => ['adopted', FlowWriteOutcomes::UPDATED],
			'present'   => ['present', FlowWriteOutcomes::UNCHANGED],
			'ambiguous' => ['ambiguous', FlowWriteOutcomes::SKIPPED],
			'unmatched' => ['unmatched', FlowWriteOutcomes::SKIPPED],
			'deleted'   => ['deleted', FlowWriteOutcomes::DELETED],
			'absent'    => ['absent', FlowWriteOutcomes::SKIPPED],
			'failed'    => ['failed', FlowWriteOutcomes::FAILED],
			'unknown'   => ['something-else', FlowWriteOutcomes::SKIPPED],
		];
	}//end outcomeProvider()

	#[DataProvider('outcomeProvider')]
	public function testMarkedMapsNoteOutcomeToEngineOutcome(string $note, string $expected): void {
		$item   = [FlowItems::JSON => ['_note' => ['outcome' => $note]]];
		$marked = (new ObjectNoteWriteOutcome())->marked($item);

		$this->assertSame($expected, $marked[FlowItems::JSON][FlowWriteOutcomes::ITEM_KEY]['outcome']);
	}//end testMarkedMapsNoteOutcomeToEngineOutcome()

	public function testMarkedCarriesStringReasonAsError(): void {
		$item   = [FlowItems::JSON => ['_note' => ['outcome' => 'failed', 'reason' => 'boom']]];
		$marked = (new ObjectNoteWriteOutcome())->marked($item);

		$this->assertSame('boom', $marked[FlowItems::JSON][FlowWriteOutcomes::ITEM_KEY]['error']);
	}//end testMarkedCarriesStringReasonAsError()

	public function testMarkedIgnoresNonStringReason(): void {
		$item   = [FlowItems::JSON => ['_note' => ['outcome' => 'failed', 'reason' => ['x']]]];
		$marked = (new ObjectNoteWriteOutcome())->marked($item);

		$this->assertNull($marked[FlowItems::JSON][FlowWriteOutcomes::ITEM_KEY]['error']);
	}//end testMarkedIgnoresNonStringReason()

	public function testMarkedWithoutNoteSkipsAndKeepsOtherData(): void {
		$item   = ['id' => 7, FlowItems::JSON => ['title' => 'keep']];
		$marked = (new ObjectNoteWriteOutcome())->marked($item);

		$this->assertSame(FlowWriteOutcomes::SKIPPED, $marked[FlowItems::JSON][FlowWriteOutcomes::ITEM_KEY]['outcome']);
		$this->assertSame('keep', $marked[FlowItems::JSON]['title']);
		$this->assertSame(7, $marked['id']);
	}//end testMarkedWithoutNoteSkipsAndKeepsOtherData()
}//end class
