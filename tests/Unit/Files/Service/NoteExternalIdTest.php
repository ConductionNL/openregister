<?php

/**
 * Tests for the source id kept on a copied note.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\NoteExternalId;
use OCP\Comments\IComment;
use PHPUnit\Framework\TestCase;

/**
 * NoteExternalId writes the trimmed source id into the comment metadata and reads it back as a field.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
final class NoteExternalIdTest extends TestCase {

	/**
	 * A comment double whose metadata starts as given.
	 *
	 * @param mixed $metaData The stored metadata.
	 *
	 * @return IComment
	 */
	private function comment(mixed $metaData): IComment {
		$comment = $this->createMock(originalClassName: IComment::class);
		$comment->method('getMetaData')->willReturn($metaData);
		return $comment;
	}//end comment()

	/**
	 * The trimmed id is added beside the metadata already there.
	 *
	 * @return void
	 */
	public function testApplyKeepsOtherMetadataAndTrims(): void {
		$comment = $this->comment(metaData: ['origin' => 'sync']);
		$comment->expects($this->once())->method('setMetaData')->with(['origin' => 'sync', NoteExternalId::KEY => 'abc-1']);

		(new NoteExternalId())->apply(comment: $comment, externalId: '  abc-1 ');
	}//end testApplyKeepsOtherMetadataAndTrims()

	/**
	 * Metadata that is not an array starts over as a map.
	 *
	 * @return void
	 */
	public function testApplyOnEmptyMetadata(): void {
		$comment = $this->comment(metaData: null);
		$comment->expects($this->once())->method('setMetaData')->with([NoteExternalId::KEY => 'abc-2']);

		(new NoteExternalId())->apply(comment: $comment, externalId: 'abc-2');
	}//end testApplyOnEmptyMetadata()

	/**
	 * No id, or only whitespace, writes nothing.
	 *
	 * @return void
	 */
	public function testApplyWritesNothingWithoutAnId(): void {
		foreach ([null, '', '   '] as $externalId) {
			$comment = $this->comment(metaData: []);
			$comment->expects($this->never())->method('setMetaData');
			(new NoteExternalId())->apply(comment: $comment, externalId: $externalId);
		}
	}//end testApplyWritesNothingWithoutAnId()

	/**
	 * The stored id reads back as the externalId field; anything else gives no field.
	 *
	 * @return void
	 */
	public function testFieldReadsTheStoredId(): void {
		$ids = new NoteExternalId();

		self::assertSame(expected: ['externalId' => 'abc-1'], actual: $ids->field(comment: $this->comment(metaData: [NoteExternalId::KEY => 'abc-1'])));
		self::assertSame(expected: [], actual: $ids->field(comment: $this->comment(metaData: null)));
		self::assertSame(expected: [], actual: $ids->field(comment: $this->comment(metaData: ['origin' => 'sync'])));
		self::assertSame(expected: [], actual: $ids->field(comment: $this->comment(metaData: [NoteExternalId::KEY => 42])));
	}//end testFieldReadsTheStoredId()
}//end class
