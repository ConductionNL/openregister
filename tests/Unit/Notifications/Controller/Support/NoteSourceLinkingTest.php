<?php

/**
 * Tests for linking a note to its source through the note API.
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
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCA\OpenRegister\Notifications\Controller\Support\NoteEditing;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NotesOptionalServices;
use OCA\OpenRegister\Notifications\Controller\Support\NoteVisibilityGuard;
use OCA\OpenRegister\Notifications\Controller\Support\ObjectNote;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * An administrator links a note to its source; nobody else does.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-an-administrator-links-a-note-to-its-source-through-the-note-api-req-syn-008
 */
final class NoteSourceLinkingTest extends TestCase {

	/**
	 * The note service.
	 *
	 * @var NoteServiceInterface&MockObject
	 */
	private NoteServiceInterface&MockObject $notes;

	/**
	 * The object the note hangs on.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $object;

	/**
	 * Set up the note service and the object.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->notes  = $this->createMock(NoteServiceInterface::class);
		$this->object = new ObjectEntity();
		$this->object->setUuid('obj-1');
	}//end setUp()

	/**
	 * The administrators of a caller who is, or is not, an administrator.
	 *
	 * @param string|null $uid     The caller, or null for no caller.
	 * @param boolean     $isAdmin Whether the caller is an administrator.
	 *
	 * @return TimelineAudience The reader's audience.
	 */
	private function administrators(?string $uid, bool $isAdmin): TimelineAudience {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $id): bool => $isAdmin === true && $id === $uid);

		return new TimelineAudience(userSession: $session, groups: $groups);
	}//end administrators()

	/**
	 * The note editing, with or without administrators.
	 *
	 * @param TimelineAudience|null $administrators The reader's audience.
	 *
	 * @return NoteEditing The editing.
	 */
	private function editing(?TimelineAudience $administrators): NoteEditing {
		$services = new NotesControllerServices(
			noteService: $this->notes,
			objectService: $this->createMock(ObjectOperationsInterface::class),
			visibility: $this->createMock(TimelineVisibilityService::class),
			timeline: $this->createMock(TimelineWriteService::class),
			optional: new NotesOptionalServices(audience: $administrators)
		);

		return new NoteEditing(services: $services, guard: new NoteVisibilityGuard(services: $services));
	}//end editing()

	/**
	 * An administrator's source link is written through linkNote; text and visibility are not touched.
	 *
	 * @return void
	 */
	public function testAnAdministratorLinksANoteToItsSource(): void {
		$this->notes->expects($this->once())->method('requireNoteOf')->with('obj-1', 7);
		$this->notes->expects($this->never())->method('editNote');
		$this->notes->expects($this->once())->method('linkNote')
			->with(
				7,
				$this->callback(static fn (NoteSource $source): bool => $source->toArray() === ['system' => 'tracker', 'externalId' => 'c-1'])
			)
			->willReturn(['id' => 7, 'externalId' => 'c-1']);

		$response = $this->editing(administrators: $this->administrators(uid: 'admin', isAdmin: true))->update(
			target: new ObjectNote(object: $this->object, noteId: 7),
			data: ['sourceLink' => ['system' => 'tracker', 'externalId' => 'c-1'], 'message' => 'ignored']
		);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['id' => 7, 'externalId' => 'c-1'], $response->getData());
	}//end testAnAdministratorLinksANoteToItsSource()

	/**
	 * A plain user, a caller without a session and a server without administrators are all refused with 403.
	 *
	 * @return void
	 */
	public function testANonAdministratorIsRefused(): void {
		$this->notes->expects($this->never())->method('linkNote');
		$this->notes->expects($this->never())->method('editNote');
		$target = new ObjectNote(object: $this->object, noteId: 7);
		$data   = ['sourceLink' => ['externalId' => 'c-1']];

		foreach ([$this->administrators(uid: 'alice', isAdmin: false), $this->administrators(uid: null, isAdmin: true), null] as $administrators) {
			$response = $this->editing(administrators: $administrators)->update(target: $target, data: $data);
			$this->assertSame(403, $response->getStatus());
		}
	}//end testANonAdministratorIsRefused()

	/**
	 * A link without a source id, or no map at all, is refused with 400.
	 *
	 * @return void
	 */
	public function testALinkWithoutASourceIdIsRefused(): void {
		$this->notes->expects($this->never())->method('linkNote');
		$editing = $this->editing(administrators: $this->administrators(uid: 'admin', isAdmin: true));
		$target  = new ObjectNote(object: $this->object, noteId: 7);

		foreach ([['system' => 'tracker'], 'c-1', null] as $raw) {
			$response = $editing->update(target: $target, data: ['sourceLink' => $raw]);
			$this->assertSame(400, $response->getStatus());
		}
	}//end testALinkWithoutASourceIdIsRefused()
}//end class
