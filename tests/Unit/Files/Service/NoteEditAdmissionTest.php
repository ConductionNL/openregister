<?php

/**
 * Unit tests for NoteEditAdmission.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Files\Service\NoteEditAdmission;
use OCA\OpenRegister\Files\Service\NoteLockService;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCP\Comments\IComment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Which edits of a note go through and which are refused.
 */
class NoteEditAdmissionTest extends TestCase {

	/** @var NoteLockService&MockObject */
	private NoteLockService $lockService;

	/** @var ObjectTimelineInterface&MockObject */
	private ObjectTimelineInterface $visibility;

	private NoteEditAdmission $admission;

	protected function setUp(): void {
		parent::setUp();
		$this->lockService = $this->createMock(NoteLockService::class);
		$this->visibility  = $this->createMock(ObjectTimelineInterface::class);
		$this->visibility->method('normalise')->willReturnCallback(static fn (?string $value): string => strtolower(trim((string)$value)));
		$this->admission = new NoteEditAdmission(lockService: $this->lockService, visibility: $this->visibility);
	}

	/**
	 * A note written by the given user.
	 */
	private function noteBy(string $uid): IComment {
		$comment = $this->createMock(IComment::class);
		$comment->method('getActorType')->willReturn('users');
		$comment->method('getActorId')->willReturn($uid);
		$comment->method('getId')->willReturn('7');
		return $comment;
	}

	public function testALockedNoteIsRefusedBeforeAnythingElse(): void {
		$this->lockService->method('isLocked')->willReturn(true);

		try {
			$this->admission->assertMayEdit(
				note: ['comment' => $this->noteBy('bob'), 'audience' => ['hr']],
				editing: ['edit' => new NoteEdit(message: 'new', visibility: NoteDraft::PUBLIC_VISIBILITY), 'userId' => 'alice']
			);
			$this->fail('A locked note must be refused.');
		} catch (NoteLockedException $locked) {
			$this->assertSame(7, $locked->getNoteId());
		}
	}

	public function testAGroupNoteCannotBeMadePublic(): void {
		$this->expectException(NoteEditForbiddenException::class);
		$this->admission->assertMayEdit(
			note: ['comment' => $this->noteBy('alice'), 'audience' => ['hr']],
			editing: ['edit' => new NoteEdit(visibility: ' ' . strtoupper(NoteDraft::PUBLIC_VISIBILITY) . ' '), 'userId' => 'alice']
		);
	}

	public function testAGroupNoteMayStayInternal(): void {
		$this->admission->assertMayEdit(
			note: ['comment' => $this->noteBy('alice'), 'audience' => ['hr']],
			editing: ['edit' => new NoteEdit(visibility: 'internal'), 'userId' => 'alice']
		);
		$this->addToAssertionCount(1);
	}

	public function testANoteWithoutGroupsMayBeMadePublic(): void {
		$this->admission->assertMayEdit(
			note: ['comment' => $this->noteBy('alice'), 'audience' => []],
			editing: ['edit' => new NoteEdit(visibility: NoteDraft::PUBLIC_VISIBILITY), 'userId' => 'alice']
		);
		$this->addToAssertionCount(1);
	}

	public function testSomeoneElsesTextIsRefusedWithoutTheManageRight(): void {
		$this->expectException(NoteEditForbiddenException::class);
		$this->admission->assertMayEdit(
			note: ['comment' => $this->noteBy('bob'), 'audience' => []],
			editing: ['edit' => new NoteEdit(message: 'rewritten'), 'userId' => 'alice']
		);
	}

	public function testAManagerMayRewriteSomeoneElsesText(): void {
		$this->admission->assertMayEdit(
			note: ['comment' => $this->noteBy('bob'), 'audience' => []],
			editing: ['edit' => new NoteEdit(message: 'rewritten', mayManage: true), 'userId' => 'alice']
		);
		$this->addToAssertionCount(1);
	}

	public function testTheAuthorMayRewriteTheirOwnText(): void {
		$this->admission->assertMayEdit(
			note: ['comment' => $this->noteBy('alice'), 'audience' => []],
			editing: ['edit' => new NoteEdit(message: 'rewritten'), 'userId' => 'alice']
		);
		$this->addToAssertionCount(1);
	}

	public function testAVisibilityOnlyEditOfSomeoneElsesNoteIsNotATextRewrite(): void {
		$this->admission->assertMayEdit(
			note: ['comment' => $this->noteBy('bob'), 'audience' => []],
			editing: ['edit' => new NoteEdit(visibility: 'internal'), 'userId' => 'alice']
		);
		$this->addToAssertionCount(1);
	}
}
