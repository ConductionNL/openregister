<?php

/**
 * NoteComments loads note comments, reads and writes their visibility and audience, and shapes them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- PHPUnit fixture properties are named by their type.
// phpcs:disable Squiz.PHP.DisallowInlineIf.Found -- PHPUnit fixture defaults.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteComments;
use OCA\OpenRegister\Files\Service\NoteContext;
use OCA\OpenRegister\Files\Service\NoteStore;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentsNotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class NoteCommentsTest extends TestCase {
	private ICommentsManager&MockObject $commentsManager;
	private IUserSession&MockObject $userSession;
	private IUserManager&MockObject $userManager;
	private NoteVersionService&MockObject $versions;
	private AudienceGroupCheckInterface&MockObject $audience;

	protected function setUp(): void {
		$this->commentsManager = $this->createMock(ICommentsManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->versions = $this->createMock(NoteVersionService::class);
		$this->audience = $this->createMock(AudienceGroupCheckInterface::class);
	}

	private function comments(bool $withAudience = true): NoteComments {
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('normalise')->willReturnCallback(
			static fn (?string $value): string => ($value === 'public') ? 'public' : 'internal'
		);

		return new NoteComments(
			store: new NoteStore(commentsManager: $this->commentsManager, versions: $this->versions),
			context: new NoteContext(
				accounts: new NoteAccounts(userSession: $this->userSession, userManager: $this->userManager),
				timeline: new NoteTimeline(visibility: $visibility, audience: ($withAudience === true) ? $this->audience : null)
			)
		);
	}

	private function comment(array $metaData = [], string $actorId = 'anna'): IComment&MockObject {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn('7');
		$comment->method('getMessage')->willReturn('Checked the permit');
		$comment->method('getActorType')->willReturn('users');
		$comment->method('getActorId')->willReturn($actorId);
		$comment->method('getCreationDateTime')->willReturn(new \DateTime('2026-12-01T10:00:00+00:00'));
		$comment->method('getMetaData')->willReturn($metaData);

		return $comment;
	}

	private function user(string $uid, string $name): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn($name);

		return $user;
	}

	public function testTheStoreAndContextAreTheOnesItWasBuiltWith(): void {
		$comments = $this->comments();

		$this->assertSame($this->commentsManager, $comments->store->commentsManager);
		$this->assertSame($this->versions, $comments->store->versions);
		$this->assertSame($this->userSession, $comments->context->accounts->userSession);
		$this->assertSame($this->audience, $comments->context->timeline->audience);
	}

	public function testLoadAnswers404ForAMissingNote(): void {
		$this->commentsManager->method('get')->willThrowException(new CommentsNotFoundException());

		try {
			$this->comments()->load(5);
			$this->fail('A missing note must be refused');
		} catch (Exception $e) {
			$this->assertSame('Note not found', $e->getMessage());
			$this->assertSame(404, $e->getCode());
		}
	}

	public function testFindGivesNullForAMissingNoteAndTheCommentOtherwise(): void {
		$comment = $this->comment();
		$this->commentsManager->method('get')->willReturnCallback(
			static function (string $id) use ($comment): IComment {
				if ($id === '7') {
					return $comment;
				}

				throw new CommentsNotFoundException();
			}
		);

		$this->assertNull($this->comments()->find(5));
		$this->assertSame($comment, $this->comments()->find(7));
	}

	public function testReadableAnswers404WhenTheReaderIsOutsideTheAudience(): void {
		$this->commentsManager->method('get')->willReturn($this->comment(['audienceGroups' => ['legal']]));
		$this->audience->method('mayReadGroups')->with(['legal'])->willReturn(false);

		$this->expectException(Exception::class);
		$this->expectExceptionCode(404);
		$this->comments()->readable(7);
	}

	public function testReadableGivesTheCommentToAReaderInTheAudience(): void {
		$comment = $this->comment(['audienceGroups' => ['legal']]);
		$this->commentsManager->method('get')->willReturn($comment);
		$this->audience->method('mayReadGroups')->willReturn(true);

		$this->assertSame($comment, $this->comments()->readable(7));
	}

	public function testANoteWithoutAudienceIsReadableAndARestrictedOneNeedsTheCheck(): void {
		$this->assertTrue($this->comments(false)->mayReadNote(['audienceGroups' => []]));
		$this->assertFalse($this->comments(false)->mayReadNote(['audienceGroups' => ['legal']]));
	}

	public function testReadAudienceDropsEmptyGroupsAndToleratesMissingMetadata(): void {
		$comments = $this->comments();

		$this->assertSame(['legal', 'hr'], $comments->readAudience($this->comment(['audienceGroups' => ['legal', '', 'hr']])));
		$this->assertSame([], $comments->readAudience($this->comment(['audienceGroups' => 'legal'])));
		$this->assertSame([], $comments->readAudience($this->comment()));
	}

	public function testVisibilityIsReadNormalisedAndWrittenKeepingOtherKeys(): void {
		$comments = $this->comments();
		$this->assertSame('public', $comments->readVisibility($this->comment(['visibility' => 'public'])));
		$this->assertSame('internal', $comments->readVisibility($this->comment(['visibility' => 42])));

		$comment = $this->comment(['externalId' => 'x-1']);
		$comment->expects($this->once())->method('setMetaData')->with(['externalId' => 'x-1', 'visibility' => 'public']);
		$comments->applyVisibility($comment, 'public');
	}

	public function testTheSessionAuthorIsTheSignedInUserAndNobodyIsRefused(): void {
		$this->userSession->method('getUser')->willReturnOnConsecutiveCalls($this->user('anna', 'Anna'), null);
		$comments = $this->comments();

		$this->assertSame('anna', $comments->sessionAuthor()->id);
		$this->expectExceptionMessage('No user logged in');
		$comments->sessionAuthor();
	}

	public function testEditSummariesAreMergedPerNoteFromOneQuery(): void {
		$this->versions->expects($this->once())->method('summaries')->with([1, 2])
			->willReturn([2 => ['edited' => true]]);

		$notes = $this->comments()->withEditSummaries([['id' => 1], ['id' => 2]]);

		$this->assertSame([['id' => 1], ['id' => 2, 'edited' => true]], $notes);
	}

	public function testToArrayShapesTheNoteForTheCaller(): void {
		$this->userManager->method('get')->with('anna')->willReturn($this->user('anna', 'Anna de Vries'));
		$this->userSession->method('getUser')->willReturn($this->user('anna', 'Anna de Vries'));

		$note = $this->comments()->toArray($this->comment(['visibility' => 'public', 'audienceGroups' => ['legal']]));

		$this->assertSame(7, $note['id']);
		$this->assertSame('Checked the permit', $note['message']);
		$this->assertSame('Anna de Vries', $note['actorDisplayName']);
		$this->assertSame('2026-12-01T10:00:00+00:00', $note['createdAt']);
		$this->assertTrue($note['isCurrentUser']);
		$this->assertSame('public', $note['visibility']);
		$this->assertSame(['legal'], $note['audienceGroups']);
		$this->assertFalse($note['locked']);
		$this->assertNull($note['lockedByDisplayName']);
	}
}
