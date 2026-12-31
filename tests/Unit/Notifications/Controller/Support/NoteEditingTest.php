<?php

/**
 * Tests for editing and locking a note through the note API.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Notifications\Controller\Support\NoteEditing;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NoteVisibilityGuard;
use OCA\OpenRegister\Notifications\Controller\Support\ObjectNote;
use OCA\OpenRegister\Notifications\Service\NoteVisibilityMove;
use OCA\OpenRegister\Notifications\Service\Timeline\NoteRewrite;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class NoteEditingTest extends TestCase {

	private NoteServiceInterface&MockObject $notes;

	private TimelineVisibilityServiceInterface&MockObject $visibility;

	private TimelineWriteService&MockObject $timeline;

	private ObjectEntity $object;

	private NoteEditing $editing;

	protected function setUp(): void {
		parent::setUp();
		$this->notes      = $this->createMock(NoteServiceInterface::class);
		$this->visibility = $this->createMock(TimelineVisibilityServiceInterface::class);
		$this->timeline   = $this->createMock(TimelineWriteService::class);
		$this->object     = new ObjectEntity();
		$this->object->setUuid('obj-1');

		$services      = new NotesControllerServices(
			noteService: $this->notes,
			objectService: $this->createMock(ObjectOperationsInterface::class),
			visibility: $this->visibility,
			timeline: $this->timeline,
		);
		$this->editing = new NoteEditing(services: $services, guard: new NoteVisibilityGuard(services: $services));
	}//end setUp()

	private function target(): ObjectNote {
		return new ObjectNote(object: $this->object, noteId: 7);
	}//end target()

	public function testAMessageEditWritesAndRecordsTheEdit(): void {
		$this->notes->expects($this->once())->method('requireNoteOf')->with('obj-1', 7);
		$this->visibility->method('mayManageObject')->willReturn(true);
		$this->notes->expects($this->once())->method('editNote')
			->with(
				7,
				$this->callback(static fn (NoteEdit $edit): bool => $edit->message === 'new text' && $edit->visibility === null && $edit->mayManage === true)
			)
			->willReturn(['id' => 7, 'message' => 'new text']);
		$this->notes->expects($this->once())->method('auditEdit');
		$this->visibility->expects($this->never())->method('auditNoteMove');
		$this->timeline->expects($this->once())->method('rewrite')
			->with(
				$this->object,
				$this->callback(static fn (NoteRewrite $rewrite): bool => $rewrite->commentId === 7 && $rewrite->message === 'new text' && $rewrite->visibility === null)
			);

		$response = $this->editing->update(target: $this->target(), data: ['message' => 'new text']);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['id' => 7, 'message' => 'new text'], $response->getData());
	}//end testAMessageEditWritesAndRecordsTheEdit()

	public function testAnEmptyOrMissingMessageIsRefused(): void {
		$this->notes->expects($this->never())->method('editNote');
		$this->timeline->expects($this->never())->method('rewrite');

		foreach ([[], ['message' => ''], ['message' => null]] as $data) {
			$response = $this->editing->update(target: $this->target(), data: $data);
			$this->assertSame(400, $response->getStatus());
			$this->assertSame(['error' => 'Note message is required'], $response->getData());
		}
	}//end testAnEmptyOrMissingMessageIsRefused()

	public function testAnUnknownVisibilityIsRefused(): void {
		$this->visibility->method('isKnownValue')->willReturn(false);
		$this->notes->expects($this->never())->method('editNote');

		$response = $this->editing->update(target: $this->target(), data: ['visibility' => 'secret']);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Visibility must be either internal or public'], $response->getData());
	}//end testAnUnknownVisibilityIsRefused()

	public function testAVisibilityChangeWithoutPermissionIsRefused(): void {
		$this->visibility->method('isKnownValue')->willReturn(true);
		$this->visibility->method('mayManage')->willReturn(false);
		$this->notes->expects($this->never())->method('editNote');

		$response = $this->editing->update(target: $this->target(), data: ['visibility' => 'public']);

		$this->assertSame(403, $response->getStatus());
	}//end testAVisibilityChangeWithoutPermissionIsRefused()

	public function testAVisibilityMoveIsWrittenAndAudited(): void {
		$this->visibility->method('isKnownValue')->willReturn(true);
		$this->visibility->method('mayManage')->willReturn(true);
		$this->visibility->method('mayManageObject')->willReturn(true);
		$this->notes->method('getNote')->with(7)->willReturn(['visibility' => 'internal']);
		$this->notes->expects($this->once())->method('editNote')
			->with(
				7,
				$this->callback(static fn (NoteEdit $edit): bool => $edit->message === null && $edit->visibility === 'public')
			)
			->willReturn(['id' => 7, 'visibility' => 'public']);
		$this->notes->expects($this->never())->method('auditEdit');
		$this->visibility->expects($this->once())->method('auditNoteMove')
			->with(
				$this->object,
				$this->callback(static fn (NoteVisibilityMove $move): bool => $move->noteId === 7 && $move->from === 'internal' && $move->to === 'public')
			);

		$response = $this->editing->update(target: $this->target(), data: ['visibility' => 'public']);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('public', $response->getData()['visibility']);
	}//end testAVisibilityMoveIsWrittenAndAudited()

	public function testAManagerLocksAndTheFirstLockIsAudited(): void {
		$this->notes->expects($this->once())->method('requireNoteOf')->with('obj-1', 7);
		$this->notes->method('getNote')->willReturn(['locked' => false]);
		$this->visibility->method('mayManageObject')->willReturn(true);
		$this->notes->expects($this->once())->method('lockNoteAsManager')->with(7)->willReturn(['id' => 7, 'locked' => true]);
		$this->notes->expects($this->never())->method('lockNote');
		$this->notes->expects($this->once())->method('auditLock');

		$response = $this->editing->lock(object: $this->object, noteId: 7);

		$this->assertSame(['id' => 7, 'locked' => true], $response->getData());
	}//end testAManagerLocksAndTheFirstLockIsAudited()

	public function testAnOrdinaryUserLocksAsThemselvesAndAnAlreadyLockedNoteIsNotAuditedAgain(): void {
		$this->notes->method('getNote')->willReturn(['locked' => true]);
		$this->visibility->method('mayManageObject')->willReturn(false);
		$this->notes->expects($this->once())->method('lockNote')->with(7)->willReturn(['id' => 7, 'locked' => true]);
		$this->notes->expects($this->never())->method('lockNoteAsManager');
		$this->notes->expects($this->never())->method('auditLock');

		$response = $this->editing->lock(object: $this->object, noteId: 7);

		$this->assertSame(200, $response->getStatus());
	}//end testAnOrdinaryUserLocksAsThemselvesAndAnAlreadyLockedNoteIsNotAuditedAgain()
}//end class
