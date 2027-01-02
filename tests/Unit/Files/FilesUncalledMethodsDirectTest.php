<?php

/**
 * Direct calls of public lib/Files methods no test called by name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Files
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\InvalidNoteParentException;
use OCA\OpenRegister\Files\Controller\Support\ProvidedTextBody;
use OCA\OpenRegister\Files\Service\ChunkSizing;
use OCA\OpenRegister\Files\Service\File\SanitizationHiddenCounts;
use OCA\OpenRegister\Files\Service\NoteReplies;
use OCA\OpenRegister\Files\Service\SplitLevel;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentsNotFoundException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * SplitLevel::deeper, NoteReplies, SanitizationHiddenCounts::toArray and ProvidedTextBody::toRequest.
 */
class FilesUncalledMethodsDirectTest extends TestCase {

	public function testADeeperSplitLevelDropsTheFirstSeparatorAndKeepsTheSizing(): void {
		$sizing = new ChunkSizing(size: 1000, overlap: 100);
		$level  = new SplitLevel(separators: ["\n\n", "\n", ' '], sizing: $sizing);

		$deeper = $level->deeper();

		$this->assertSame(["\n", ' '], $deeper->separators);
		$this->assertSame($sizing, $deeper->sizing);
		$this->assertSame(["\n\n", "\n", ' '], $level->separators);
		$this->assertSame([], $deeper->deeper()->deeper()->deeper()->separators);
	}//end testADeeperSplitLevelDropsTheFirstSeparatorAndKeepsTheSizing()

	/**
	 * Replies over a comments manager holding the given notes by id.
	 *
	 * @param array<string, IComment> $notes Notes by id.
	 *
	 * @return NoteReplies
	 */
	private function replies(array $notes): NoteReplies {
		$manager = $this->createMock(ICommentsManager::class);
		$manager->method('get')->willReturnCallback(
			static function (string $id) use ($notes): IComment {
				if (isset($notes[$id]) === false) {
					throw new CommentsNotFoundException();
				}

				return $notes[$id];
			}
		);

		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturnCallback(static fn (?string $value): string => ($value ?? 'public'));

		return new NoteReplies(commentsManager: $manager, visibility: $visibility);
	}//end replies()

	/**
	 * A note on an object.
	 *
	 * @param string      $objectUuid The object it is on.
	 * @param string|null $visibility Its stored visibility.
	 * @param string      $type       Its object type.
	 *
	 * @return IComment
	 */
	private function note(string $objectUuid, ?string $visibility, string $type='openregister'): IComment {
		$note = $this->createMock(IComment::class);
		$note->method('getObjectType')->willReturn($type);
		$note->method('getObjectId')->willReturn($objectUuid);
		$note->method('getMetaData')->willReturn(($visibility === null ? null : ['visibility' => $visibility]));

		return $note;
	}//end note()

	public function testAReplyToAnInternalNoteIsInternalWhateverItAsksFor(): void {
		$reply = $this->createMock(IComment::class);
		$reply->expects($this->once())->method('setParentId')->with('5');

		$replies = $this->replies(['5' => $this->note('obj-1', 'internal')]);

		$this->assertSame('internal', $replies->attach($reply, new NoteDraft(objectUuid: 'obj-1', message: 'ok', visibility: 'public', parentId: 5)));
	}//end testAReplyToAnInternalNoteIsInternalWhateverItAsksFor()

	public function testAReplyToAPublicNoteKeepsItsOwnVisibility(): void {
		$replies = $this->replies(['5' => $this->note('obj-1', null)]);

		$this->assertSame('internal', $replies->attach($this->createMock(IComment::class), new NoteDraft(objectUuid: 'obj-1', message: 'ok', visibility: 'internal', parentId: 5)));
		$this->assertNull($replies->attach($this->createMock(IComment::class), new NoteDraft(objectUuid: 'obj-1', message: 'ok', parentId: 5)));
	}//end testAReplyToAPublicNoteKeepsItsOwnVisibility()

	/**
	 * Parents a reply may not hang under.
	 *
	 * @return array<string, array{0: array<string, string|null>, 1: NoteDraft}>
	 */
	public static function invalidParents(): array {
		return [
			'missing parent'          => [[], new NoteDraft(objectUuid: 'obj-1', message: 'x', parentId: 9)],
			'note on another object'  => [['uuid' => 'obj-2', 'type' => 'openregister'], new NoteDraft(objectUuid: 'obj-1', message: 'x', parentId: 5)],
			'comment of another app'  => [['uuid' => 'obj-1', 'type' => 'files'], new NoteDraft(objectUuid: 'obj-1', message: 'x', parentId: 5)],
			'parent readable elsewhere' => [['uuid' => 'obj-1', 'type' => 'openregister'], new NoteDraft(objectUuid: 'obj-1', message: 'x', parentId: 5, readable: 'internal')],
		];
	}//end invalidParents()

	/**
	 * @param array<string, string|null> $parent The parent note, empty for none.
	 * @param NoteDraft                  $draft  The reply.
	 *
	 * @return void
	 */
	#[DataProvider('invalidParents')]
	public function testAReplyUnderAnInvalidParentIsRefused(array $parent, NoteDraft $draft): void {
		$notes = [];
		if ($parent !== []) {
			$notes['5'] = $this->note($parent['uuid'], null, $parent['type']);
		}

		$reply = $this->createMock(IComment::class);
		$reply->expects($this->never())->method('setParentId');

		$this->expectException(InvalidNoteParentException::class);
		$this->replies($notes)->attach($reply, $draft);
	}//end testAReplyUnderAnInvalidParentIsRefused()

	public function testReplyFieldsNameTheParentAndWhetherItWasDeleted(): void {
		$topLevel = $this->createMock(IComment::class);
		$topLevel->method('getParentId')->willReturn('0');
		$topLevel->method('getChildrenCount')->willReturn(3);

		$replyToKnown = $this->createMock(IComment::class);
		$replyToKnown->method('getParentId')->willReturn('5');
		$replyToKnown->method('getChildrenCount')->willReturn(0);

		$replyToGone = $this->createMock(IComment::class);
		$replyToGone->method('getParentId')->willReturn('8');
		$replyToGone->method('getChildrenCount')->willReturn(1);

		$replies = $this->replies(['6' => $this->note('obj-1', null)]);

		$this->assertSame(['parentId' => null, 'replyCount' => 3, 'parentDeleted' => false], $replies->fields($topLevel));
		$this->assertSame(['parentId' => 5, 'replyCount' => 0, 'parentDeleted' => false], $replies->fields($replyToKnown, [5]));
		$this->assertSame(['parentId' => 8, 'replyCount' => 1, 'parentDeleted' => true], $replies->fields($replyToGone, [5]));
	}//end testReplyFieldsNameTheParentAndWhetherItWasDeleted()

	public function testIdsOfListsEachCommentsIdAsAnInteger(): void {
		$one = $this->createMock(IComment::class);
		$one->method('getId')->willReturn('12');
		$two = $this->createMock(IComment::class);
		$two->method('getId')->willReturn('7');

		$this->assertSame([12, 7], $this->replies([])->idsOf([$one, $two]));
		$this->assertSame([], $this->replies([])->idsOf([]));
	}//end testIdsOfListsEachCommentsIdAsAnInteger()

	public function testHiddenCountsSerialiseEveryCountByName(): void {
		$this->assertSame(
			['hiddenSheetsRemoved' => 1, 'hiddenRowsCleared' => 2, 'hiddenColumnsCleared' => 3, 'hiddenSlidesRemoved' => 4, 'speakerNotesRemoved' => 5],
			(new SanitizationHiddenCounts(new \OCA\OpenRegister\Files\Service\File\SpreadsheetHiddenCounts(1, 2, 3), new \OCA\OpenRegister\Files\Service\File\PresentationHiddenCounts(4, 5)))->toArray()
		);
		$this->assertSame([0, 0, 0, 0, 0], array_values((new SanitizationHiddenCounts())->toArray()));
	}//end testHiddenCountsSerialiseEveryCountByName()

	public function testAProvidedTextBodyBecomesARequest(): void {
		$request = (new ProvidedTextBody(policyContext: ['register' => 'zaken']))->toRequest(
			42,
			['text' => 'Jan de Vries', 'entityTypes' => ['person'], 'words' => [['text' => 'Jan', 'page' => 1, 'box' => [0, 0, 1, 1]]]]
		);

		$this->assertSame(42, $request->fileId);
		$this->assertSame('Jan de Vries', $request->text);
		$this->assertSame(['person'], $request->entityTypes);
		$this->assertSame('ocr', $request->method);
		$this->assertSame(1, $request->words[0]['page']);
		$this->assertSame(['register' => 'zaken'], $request->policyContext);

		$bare = (new ProvidedTextBody())->toRequest(1, ['text' => 'x']);
		$this->assertNull($bare->entityTypes);
		$this->assertNull($bare->words);
	}//end testAProvidedTextBodyBecomesARequest()

	/**
	 * Bodies that are refused, with the sentence they are refused with.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedBodies(): array {
		return [
			'no text'                  => [[], 'text is required and must be a non-empty string.'],
			'blank text'               => [['text' => "  \n"], 'text is required and must be a non-empty string.'],
			'text not a string'        => [['text' => ['a']], 'text is required and must be a non-empty string.'],
			'text too long'            => [['text' => str_repeat('a', (ProvidedTextBody::MAX_TEXT_BYTES + 1))], 'text may hold at most 10485760 bytes.'],
			'words not a list'         => [['text' => 'x', 'words' => 'Jan'], 'words must be a list of {text, page, box}.'],
			'entity types not a list'  => [['text' => 'x', 'entityTypes' => 'person'], 'entityTypes must be a list of entity type names.'],
			'an empty entity type'     => [['text' => 'x', 'entityTypes' => ['person', '']], 'entityTypes must be a list of entity type names.'],
			'an entity type not named' => [['text' => 'x', 'entityTypes' => [3]], 'entityTypes must be a list of entity type names.'],
		];
	}//end refusedBodies()

	/**
	 * @param array<string, mixed> $params  The body.
	 * @param string               $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedBodies')]
	public function testAMalformedProvidedTextBodyIsRefused(array $params, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		(new ProvidedTextBody())->toRequest(1, $params);
	}//end testAMalformedProvidedTextBodyIsRefused()

	public function testTextOfExactlyTheLimitIsAccepted(): void {
		$text = str_repeat('a', ProvidedTextBody::MAX_TEXT_BYTES);

		$this->assertSame(ProvidedTextBody::MAX_TEXT_BYTES, strlen((new ProvidedTextBody())->toRequest(1, ['text' => $text])->text));
	}//end testTextOfExactlyTheLimitIsAccepted()
}//end class
