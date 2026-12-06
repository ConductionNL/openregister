<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- PHPUnit fixture properties are named by their type.
// phpcs:disable Squiz.PHP.DisallowInlineIf.Found -- PHPUnit fixture defaults.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Unit\Controller\Support\NotesControllerFactory;
use Exception;
use OCA\OpenRegister\Notifications\Controller\NotesController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Notifications\Service\NoteVisibilityMove;

/**
 * Unit tests for NotesController
 *
 * @package OCA\OpenRegister\Tests\Unit\Controller
 */
class NotesControllerTest extends TestCase {
	private NotesController $controller;
	private IRequest&MockObject $request;
	private NoteService&MockObject $noteService;
	private ObjectService&MockObject $objectService;
	private TimelineVisibilityService&MockObject $visibility;
	private TimelineWriteService&MockObject $timeline;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->noteService = $this->createMock(NoteService::class);
		$this->objectService = $this->createMock(ObjectService::class);

		$this->visibility = $this->createMock(TimelineVisibilityService::class);
		$this->visibility->method('isKnownValue')->willReturnCallback(
			static fn (?string $value): bool => in_array($value, ['internal', 'public'], true)
		);
		$this->visibility->method('normalise')->willReturnCallback(
			static fn (?string $value): string => ($value === 'public' ? 'public' : 'internal')
		);

		// The record projection is mocked out: what this suite asserts is that
		// the notes endpoint keeps its own shape and its own answers, which is
		// exactly what task 1.3 asks for.
		$this->timeline = $this->createMock(TimelineWriteService::class);

		$this->controller = NotesControllerFactory::create(
			$this->request,
			$this->noteService,
			$this->objectService,
			$this->visibility,
			$this->timeline
		);
	}

	private function createRealObjectEntity(): ObjectEntity {
		$object = new ObjectEntity();
		$ref = new \ReflectionClass($object);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($object, 1);
		$object->setUuid('uuid-123');
		return $object;
	}

	public function testIndexReturnsNotesForObject(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);

		$notes = [['id' => 1, 'message' => 'Note 1']];
		$this->noteService->method('listNotes')->willReturn($notes);
		$this->request->method('getParams')->willReturn([]);

		$result = $this->controller->index('reg', 'schema', 'obj-id');

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('results', $data);
		$this->assertSame($notes, $data['results']);
	}

	public function testIndexReturns404WhenObjectNotFound(): void {
		$this->objectService->method('getObject')->willReturn(null);

		$result = $this->controller->index('reg', 'schema', 'nonexistent');

		$this->assertSame(404, $result->getStatus());
	}

	public function testIndexReturns404OnDoesNotExistException(): void {
		$this->objectService->method('getObject')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->index('reg', 'schema', 'obj-id');

		$this->assertSame(404, $result->getStatus());
	}

	public function testIndexReturns500OnException(): void {
		$this->objectService->method('getObject')
			->willThrowException(new Exception('DB error'));

		$result = $this->controller->index('reg', 'schema', 'obj-id');

		$this->assertSame(500, $result->getStatus());
	}

	public function testCreateReturnsCreatedNote(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);

		$note = ['id' => 1, 'message' => 'New note'];
		$this->noteService->method('createNote')->willReturn($note);
		$this->request->method('getParams')->willReturn(['message' => 'New note']);

		$result = $this->controller->create('reg', 'schema', 'obj-id');

		$this->assertSame(201, $result->getStatus());
	}

	public function testCreateReturns404WhenObjectNotFound(): void {
		$this->objectService->method('getObject')->willReturn(null);
		$this->request->method('getParams')->willReturn(['message' => 'test']);

		$result = $this->controller->create('reg', 'schema', 'nonexistent');

		$this->assertSame(404, $result->getStatus());
	}

	public function testCreateReturns400WhenMessageEmpty(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => '']);

		$result = $this->controller->create('reg', 'schema', 'obj-id');

		$this->assertSame(400, $result->getStatus());
	}

	public function testCreateReturns400OnException(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'test']);
		$this->noteService->method('createNote')
			->willThrowException(new Exception('Failed'));

		$result = $this->controller->create('reg', 'schema', 'obj-id');

		$this->assertSame(400, $result->getStatus());
	}

	public function testANoteOnARecordClosedToNewEntriesIs409NamingTheClosure(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'Nieuwe brief']);
		$this->noteService->method('createNote')->willThrowException(
			new \OCA\OpenRegister\Exception\EntriesClosedException(closure: ['by' => 'behandelaar', 'at' => '2026-11-25T10:00:00+00:00', 'reason' => 'beroep'])
		);
		$this->timeline->expects($this->never())->method('projectNote');

		$result = $this->controller->create('reg', 'schema', 'obj-id');

		$this->assertSame(409, $result->getStatus());
		$this->assertSame(['closed', 'behandelaar', '2026-11-25T10:00:00+00:00', 'beroep'], [$result->getData()['state'], $result->getData()['by'], $result->getData()['at'], $result->getData()['reason']]);
	}

	public function testDestroyReturnsSuccess(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->noteService->expects($this->once())->method('deleteNote');

		$result = $this->controller->destroy('reg', 'schema', 'obj-id', '1');

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
	}

	public function testANoteOfAnotherObjectIsNotFoundAndStays(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->noteService->method('requireNoteOf')->willThrowException(new Exception('Note not found', 404));
		$this->noteService->expects($this->never())->method('deleteNote');
		$this->noteService->expects($this->never())->method('editNote');

		$this->assertSame(404, $this->controller->destroy('reg', 'schema', 'obj-id', '1')->getStatus());
		$this->assertSame(404, $this->controller->update('reg', 'schema', 'obj-id', '1')->getStatus());
	}

	public function testTheHistoryOfANoteOfAnotherObjectIsNotFound(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->noteService->method('requireNoteOf')->willThrowException(new Exception('Note not found', 404));
		$this->noteService->expects($this->never())->method('getNote');
		$this->noteService->expects($this->never())->method('noteVersions');

		$this->assertSame(404, $this->controller->versions('reg', 'schema', 'obj-id', '1')->getStatus());
	}

	public function testDestroyReturns404WhenObjectNotFound(): void {
		$this->objectService->method('getObject')->willReturn(null);

		$result = $this->controller->destroy('reg', 'schema', 'nonexistent', '1');

		$this->assertSame(404, $result->getStatus());
	}

	public function testDestroyReturns400OnException(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->noteService->method('deleteNote')
			->willThrowException(new Exception('Delete failed'));

		$result = $this->controller->destroy('reg', 'schema', 'obj-id', '1');

		$this->assertSame(400, $result->getStatus());
	}

	public function testIndexServesAReaderThePublicViewItDidNotAskFor(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn([]);
		$this->visibility->method('mayManage')->willReturn(false);
		$this->visibility->method('effectiveFilter')->willReturn('public');

		$this->noteService->expects($this->once())
			->method('listNotes')
			->with(new ObjectNotesQuery(objectUuid: 'uuid-123', page: new ListQuery(limit: 50, offset: 0), visibility: 'public'))
			->willReturn([['id' => 2, 'message' => 'Public', 'visibility' => 'public']]);

		$result = $this->controller->index('reg', 'schema', 'obj-id');

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertSame('public', $data['visibility']);
		$this->assertFalse($data['canSetVisibility']);
		$this->assertCount(1, $data['results']);
	}

	public function testIndexLeavesAHandlerUnfiltered(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn([]);
		$this->visibility->method('mayManage')->willReturn(true);
		$this->visibility->method('effectiveFilter')->willReturn(null);

		$this->noteService->expects($this->once())
			->method('listNotes')
			->with(new ObjectNotesQuery(objectUuid: 'uuid-123', page: new ListQuery(limit: 50, offset: 0)))
			->willReturn([['id' => 1], ['id' => 2]]);

		$result = $this->controller->index('reg', 'schema', 'obj-id');

		$data = $result->getData();
		$this->assertNull($data['visibility']);
		$this->assertTrue($data['canSetVisibility']);
		$this->assertCount(2, $data['results']);
	}

	public function testCreateRefusesAReaderThatSetsTheFlag(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'Hello', 'visibility' => 'public']);
		$this->visibility->method('mayManage')->willReturn(false);
		$this->noteService->expects($this->never())->method('createNote');

		$result = $this->controller->create('reg', 'schema', 'obj-id');

		$this->assertSame(403, $result->getStatus());
	}

	public function testCreateRefusesAValueOutsideTheVocabulary(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'Hello', 'visibility' => 'everyone']);
		$this->noteService->expects($this->never())->method('createNote');

		$result = $this->controller->create('reg', 'schema', 'obj-id');

		$this->assertSame(400, $result->getStatus());
	}

	public function testCreatePassesTheFlagOnForAHandler(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'Hello', 'visibility' => 'public']);
		$this->visibility->method('mayManage')->willReturn(true);

		$this->noteService->expects($this->once())
			->method('createNote')
			->with(new NoteDraft(objectUuid: 'uuid-123', message: 'Hello', visibility: 'public'))
			->willReturn(['id' => 1, 'message' => 'Hello', 'visibility' => 'public']);

		$result = $this->controller->create('reg', 'schema', 'obj-id');

		$this->assertSame(201, $result->getStatus());
	}

	public function testUpdateRefusesAReaderThatFlipsTheFlag(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['visibility' => 'public']);
		$this->visibility->method('mayManage')->willReturn(false);
		$this->noteService->expects($this->never())->method('editNote');

		$result = $this->controller->update('reg', 'schema', 'obj-id', '5');

		$this->assertSame(403, $result->getStatus());
	}

	public function testUpdateAuditsTheMove(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['visibility' => 'public']);
		$this->visibility->method('mayManage')->willReturn(true);

		$this->noteService->method('getNote')->willReturn(['id' => 5, 'visibility' => 'internal']);
		$this->noteService->expects($this->once())
			->method('editNote')
			->with(5, $this->callback(fn (NoteEdit $edit): bool => $edit->message === null && $edit->visibility === 'public'))
			->willReturn(['id' => 5, 'visibility' => 'public']);

		$this->visibility->expects($this->once())
			->method('auditNoteMove')
			->with($object, new NoteVisibilityMove(noteId: 5, from: 'internal', to: 'public'))
			->willReturn(true);

		$result = $this->controller->update('reg', 'schema', 'obj-id', '5');

		$this->assertSame(200, $result->getStatus());
	}

	public function testUpdateWithNeitherMessageNorFlagIsRefused(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn([]);

		$result = $this->controller->update('reg', 'schema', 'obj-id', '5');

		$this->assertSame(400, $result->getStatus());
	}

	/**
	 * A note written with no kind behaves exactly as it did before this change.
	 *
	 * The payload the notes endpoint returns is the one every leaf app already
	 * renders. The record is an ADDITION beside it, carried under its own key,
	 * so a consumer reading `id`, `message` and `visibility` sees nothing new.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testAPlainNoteKeepsItsOwnShape(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'Even genoteerd']);
		$this->noteService->method('createNote')->willReturn(
			['id' => 41, 'message' => 'Even genoteerd', 'visibility' => 'internal']
		);
		$this->timeline->method('projectNote')->willReturn(null);

		$response = $this->controller->create('zaken', 'zaak', 'uuid-123');
		$data = $response->getData();

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(41, $data['id']);
		$this->assertSame('Even genoteerd', $data['message']);
		$this->assertSame('internal', $data['visibility']);
		$this->assertArrayNotHasKey('kind', $data);
		$this->assertArrayNotHasKey('fields', $data);
	}

	/**
	 * A note written the old way still becomes a searchable record.
	 *
	 * Half a timeline that cannot be searched is worse than none, so the
	 * endpoint projects. The projection never throws, and a note whose record
	 * could not be written is still returned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testANoteWrittenTheOldWayIsProjectedIntoARecord(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'Even genoteerd']);
		$this->noteService->method('createNote')->willReturn(['id' => 41, 'message' => 'Even genoteerd']);

		$entry = new \OCA\OpenRegister\Notifications\Db\TimelineEntry();
		$entry->setUuid('entry-a');
		$this->timeline->expects($this->once())->method('projectNote')->willReturn($entry);

		$this->assertSame('entry-a', $this->controller->create('zaken', 'zaak', 'uuid-123')->getData()['entryId']);
	}

	/**
	 * Deleting a note reads its record first, so its references can be forgotten.
	 *
	 * After the delete there is nothing left to look the entry up by.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testDeletingANoteForgetsWhatItPointedAt(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);

		$entry = new \OCA\OpenRegister\Notifications\Db\TimelineEntry();
		$entry->setUuid('entry-a');
		$this->timeline->expects($this->once())->method('entryForNote')->with(41)->willReturn($entry);
		$this->timeline->expects($this->once())->method('forgetNote')->with(41, 'entry-a');

		$this->assertTrue($this->controller->destroy('zaken', 'zaak', 'uuid-123', '41')->getData()['success']);
	}

	/**
	 * A locked note answers 423, not the 400 a generic failure would give.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testEditingALockedNoteAnswers423(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'rewritten']);
		$this->noteService->method('editNote')
			->willThrowException(new \OCA\OpenRegister\Exception\NoteLockedException(5));

		$this->noteService->expects($this->never())->method('auditEdit');

		$result = $this->controller->update('reg', 'schema', 'obj-id', '5');

		$this->assertSame(423, $result->getStatus());
	}

	/**
	 * A colleague who is neither the author nor a manager answers 403.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testRewritingAnothersNoteAnswers403(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'rewritten']);
		$this->noteService->method('editNote')
			->willThrowException(new \OCA\OpenRegister\Exception\NoteEditForbiddenException());

		$result = $this->controller->update('reg', 'schema', 'obj-id', '5');

		$this->assertSame(403, $result->getStatus());
	}

	/**
	 * Both answers the visibility service may give.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public static function manageAnswers(): array {
		return [
			'may manage'     => [true],
			'may not manage' => [false],
		];
	}

	/**
	 * The manage answer reaches the note service as the visibility service gave it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[DataProvider('manageAnswers')]
	public function testAnEditCarriesTheManageAnswer(bool $mayManage): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'rewritten']);
		$this->visibility->expects($this->once())
			->method('mayManageObject')
			->with($object)
			->willReturn($mayManage);

		$this->noteService->expects($this->once())
			->method('editNote')
			->with(5, new NoteEdit(message: 'rewritten', visibility: null, mayManage: $mayManage))
			->willReturn(['id' => 5, 'versionCount' => 1]);

		$this->assertSame(200, $this->controller->update('reg', 'schema', 'obj-id', '5')->getStatus());
	}

	/**
	 * An edit audits the fact on the object, naming the note, never the text.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testAnEditIsAuditedOnTheObject(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'rewritten']);
		$this->visibility->method('mayManageObject')->willReturn(true);
		$this->noteService->method('editNote')->willReturn(['id' => 5, 'versionCount' => 1]);

		$this->noteService->expects($this->once())
			->method('auditEdit')
			->with($object, ['id' => 5, 'versionCount' => 1])
			->willReturn(true);

		$this->assertSame(200, $this->controller->update('reg', 'schema', 'obj-id', '5')->getStatus());
	}

	/**
	 * A visibility-only write is not an edit, so nothing is audited as one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testMovingTheFlagIsNotAuditedAsAnEdit(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['visibility' => 'public']);
		$this->visibility->method('mayManage')->willReturn(true);
		$this->noteService->method('getNote')->willReturn(['id' => 5, 'visibility' => 'internal']);
		$this->noteService->method('editNote')->willReturn(['id' => 5, 'visibility' => 'public']);

		$this->noteService->expects($this->never())->method('auditEdit');

		$this->assertSame(200, $this->controller->update('reg', 'schema', 'obj-id', '5')->getStatus());
	}

	/**
	 * PATCH lands on the same handler as PUT, so the two cannot drift apart.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testPatchWritesTheSameNoteAsPut(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->request->method('getParams')->willReturn(['message' => 'rewritten']);
		$this->noteService->expects($this->once())
			->method('editNote')
			->willReturn(['id' => 5, 'message' => 'rewritten', 'versionCount' => 1]);

		$result = $this->controller->patch('reg', 'schema', 'obj-id', '5');

		$this->assertSame(200, $result->getStatus());
		$this->assertSame('rewritten', $result->getData()['message']);
	}

	/**
	 * The versions endpoint lists what the note used to say.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testVersionsListsThePriorTexts(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->noteService->method('getNote')->willReturn(['id' => 5, 'visibility' => 'internal']);
		$this->visibility->method('effectiveFilter')->willReturn(null);
		$this->visibility->method('filterRows')->willReturnArgument(0);
		$this->noteService->method('noteVersions')->willReturn(
			[['message' => 'Applicant called', 'author' => 'a']]
		);

		$result = $this->controller->versions('reg', 'schema', 'obj-id', '5');

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(1, $result->getData()['total']);
		$this->assertSame('Applicant called', $result->getData()['results'][0]['message']);
	}

	/**
	 * A note that is not there is a 404, not a 400.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testVersionsOfANoteThatIsNotThereAre404(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->noteService->method('getNote')->willThrowException(new Exception('Note not found'));
		$this->noteService->expects($this->never())->method('noteVersions');

		$this->assertSame(404, $this->controller->versions('reg', 'schema', 'obj-id', '5')->getStatus());
	}

	/**
	 * A reader who may not see the note may not read its history either.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testVersionsOfANoteTheCallerMayNotSeeAre404(): void {
		$object = $this->createRealObjectEntity();
		$this->objectService->method('getObject')->willReturn($object);
		$this->noteService->method('getNote')->willReturn(['id' => 5, 'visibility' => 'internal']);
		$this->visibility->method('effectiveFilter')->willReturn('public');
		$this->visibility->method('filterRows')->willReturn([]);
		$this->noteService->expects($this->never())->method('noteVersions');

		$this->assertSame(404, $this->controller->versions('reg', 'schema', 'obj-id', '5')->getStatus());
	}

	private function controllerWithAudience(): \OCA\OpenRegister\Notifications\Controller\NotesController {
		$session = $this->createMock(\OCP\IUserSession::class);
		$groups = $this->createMock(\OCP\IGroupManager::class);

		return NotesControllerFactory::create(
			$this->request,
			$this->noteService,
			$this->objectService,
			$this->visibility,
			$this->timeline,
			new \OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience(userSession: $session, groups: $groups)
		);
	}

	public function testCreatePassesTheGroupsOfANoteForNamedGroups(): void {
		$this->objectService->method('getObject')->willReturn($this->createRealObjectEntity());
		$this->request->method('getParams')->willReturn(['message' => 'Gesprek', 'audienceGroups' => ['vertrouwenspersonen']]);

		$this->noteService->expects($this->once())
			->method('createNote')
			->with(new NoteDraft(objectUuid: 'uuid-123', message: 'Gesprek', visibility: null, audienceGroups: ['vertrouwenspersonen']))
			->willReturn(['id' => 1, 'message' => 'Gesprek', 'audienceGroups' => ['vertrouwenspersonen']]);

		$this->assertSame(201, $this->controllerWithAudience()->create('reg', 'schema', 'obj-id')->getStatus());
	}

	public function testCreateRefusesGroupsOnAPublicNote(): void {
		$this->objectService->method('getObject')->willReturn($this->createRealObjectEntity());
		$this->visibility->method('mayManage')->willReturn(true);
		$this->request->method('getParams')->willReturn(['message' => 'x', 'visibility' => 'public', 'audienceGroups' => ['vertrouwenspersonen']]);
		$this->noteService->expects($this->never())->method('createNote');

		$this->assertSame(400, $this->controllerWithAudience()->create('reg', 'schema', 'obj-id')->getStatus());
	}

	public function testCreateRefusesMalformedGroups(): void {
		$this->objectService->method('getObject')->willReturn($this->createRealObjectEntity());
		$this->request->method('getParams')->willReturn(['message' => 'x', 'audienceGroups' => 'vertrouwenspersonen']);
		$this->noteService->expects($this->never())->method('createNote');

		$this->assertSame(400, $this->controllerWithAudience()->create('reg', 'schema', 'obj-id')->getStatus());
	}

	public function testCreateRefusesGroupsWhereTheInstanceCannotRestrict(): void {
		$this->objectService->method('getObject')->willReturn($this->createRealObjectEntity());
		$this->request->method('getParams')->willReturn(['message' => 'x', 'audienceGroups' => ['vertrouwenspersonen']]);
		$this->noteService->expects($this->never())->method('createNote');

		$this->assertSame(400, $this->controller->create('reg', 'schema', 'obj-id')->getStatus());
	}

	public function testAReplyToANoteTheCallerCannotReachIsRefused(): void {
		$this->objectService->method('getObject')->willReturn($this->createRealObjectEntity());
		$this->request->method('getParams')->willReturn(['message' => 'antwoord', 'parentId' => 7]);
		$this->noteService->method('requireNoteOf')->willThrowException(new \Exception('Note not found', 404));
		$this->noteService->expects($this->never())->method('createNote');

		$this->assertSame(422, $this->controller->create('reg', 'schema', 'obj-id')->getStatus());
	}
}
