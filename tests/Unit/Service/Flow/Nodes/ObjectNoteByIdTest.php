<?php

/**
 * ObjectNoteById finds the note a `dedupe: noteId` step names, only among its object's notes.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteById;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ObjectNoteById.
 */
#[CoversClass(ObjectNoteById::class)]
class ObjectNoteByIdTest extends TestCase {

	private const PRESENT = ['ids' => ['c-1' => 3], 'texts' => [3 => 'First', 5 => 'Second']];

	/**
	 * A named note on the object is found; one that is not there, or a step in another mode, is not.
	 *
	 * @return void
	 */
	public function testANamedNoteIsFoundOnlyOnItsObject(): void {
		$byId = new ObjectNoteById();

		$this->assertSame(5, $byId->named(['dedupe' => 'noteId', 'noteId' => 5], self::PRESENT));
		$this->assertNull($byId->named(['dedupe' => 'noteId', 'noteId' => 99], self::PRESENT));
		$this->assertNull($byId->named(['dedupe' => 'noteId', 'noteId' => null], self::PRESENT));
		$this->assertNull($byId->named(['dedupe' => 'externalId', 'noteId' => 5], self::PRESENT));
	}//end testANamedNoteIsFoundOnlyOnItsObject()

	/**
	 * In this mode only the named note is offered, under the step's source id; otherwise every source id.
	 *
	 * @return void
	 */
	public function testIdsOfferOnlyTheNamedNoteInThisMode(): void {
		$byId = new ObjectNoteById();

		$this->assertSame(['' => 5], $byId->ids(['dedupe' => 'noteId', 'noteId' => 5, 'externalId' => null], self::PRESENT));
		$this->assertSame(['c-9' => 5], $byId->ids(['dedupe' => 'noteId', 'noteId' => 5, 'externalId' => 'c-9'], self::PRESENT));
		$this->assertSame([], $byId->ids(['dedupe' => 'noteId', 'noteId' => 99, 'externalId' => null], self::PRESENT));
		$this->assertSame(['c-1' => 3], $byId->ids(['dedupe' => 'externalId', 'externalId' => 'c-1'], self::PRESENT));
	}//end testIdsOfferOnlyTheNamedNoteInThisMode()

	/**
	 * Both id modes answer whether the note is known; the other modes are left to the caller.
	 *
	 * @return void
	 */
	public function testKnownAnswersForBothIdModesOnly(): void {
		$byId = new ObjectNoteById();

		$this->assertTrue($byId->known(['dedupe' => 'externalId', 'externalId' => 'c-1'], self::PRESENT));
		$this->assertFalse($byId->known(['dedupe' => 'externalId', 'externalId' => null], self::PRESENT));
		$this->assertTrue($byId->known(['dedupe' => 'noteId', 'noteId' => 3], self::PRESENT));
		$this->assertFalse($byId->known(['dedupe' => 'noteId', 'noteId' => 7], self::PRESENT));
		$this->assertNull($byId->known(['dedupe' => 'message', 'message' => 'First'], self::PRESENT));
	}//end testKnownAnswersForBothIdModesOnly()

	/**
	 * A note can be adopted when it has a source id or the step finds notes by note id.
	 *
	 * @return void
	 */
	public function testANoteIsLinkableBySourceIdOrNoteIdMode(): void {
		$byId = new ObjectNoteById();

		$this->assertTrue($byId->linkable(['externalId' => 'c-1', 'dedupe' => 'externalId']));
		$this->assertTrue($byId->linkable(['externalId' => null, 'dedupe' => 'noteId']));
		$this->assertFalse($byId->linkable(['externalId' => null, 'dedupe' => 'externalId']));
	}//end testANoteIsLinkableBySourceIdOrNoteIdMode()
	/**
	 * In this mode a note without an outside id is owned through its own id; an outside id, another
	 * mode or no note leaves it as it is.
	 *
	 * @return void
	 */
	public function testANoteIsOwnedThroughItsOwnId(): void {
		$byId  = new ObjectNoteById();
		$note  = ['dedupe' => 'noteId', 'externalId' => null, 'source' => null];
		$owned = $byId->owned($note, 5);

		$this->assertSame('note:5', $owned['externalId']);
		$this->assertSame(['externalId' => 'note:5'], $owned['source']->toArray());
		$this->assertSame($note, $byId->owned($note, 0));
		$this->assertSame(['externalId' => 'c-1'] + $note, $byId->owned(['externalId' => 'c-1'] + $note, 5));
		$this->assertSame(['dedupe' => 'externalId', 'externalId' => null], $byId->owned(['dedupe' => 'externalId', 'externalId' => null], 5));
	}//end testANoteIsOwnedThroughItsOwnId()
}//end class
