<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\LinkedTaskDraft;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\SeedRelatedItems;
use OCA\OpenRegister\Service\Configuration\SeedRelatedTarget;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the seed-related-items extension to ImportHandler.
 *
 * Verifies that `_relatedItems` payloads on seed objects route to the
 * right service (FileService::addFile / NoteService::createNote /
 * TaskService::createObjectTask), that base64 file content gets decoded, and
 * that error isolation + user-context guards behave correctly.
 *
 * Tests bypass the heavy importSeedData entry point by reflecting into
 * the private processRelatedItems() method — that's where all the
 * spec-relevant logic lives, and it can be exercised without spinning
 * up the full configuration importer.
 */
class ImportHandlerSeedRelatedItemsTest extends TestCase {
	private SchemaMapper&MockObject $schemaMapper;
	private RegisterMapper&MockObject $registerMapper;
	private MagicMapper&MockObject $objectEntityMapper;
	private ConfigurationMapper&MockObject $configurationMapper;
	private MappingMapper&MockObject $mappingMapper;
	private IAppConfig&MockObject $appConfig;
	private LoggerInterface&MockObject $logger;
	private ObjectService&MockObject $objectService;

	protected function setUp(): void {
		parent::setUp();
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->objectEntityMapper = $this->createMock(MagicMapper::class);
		$this->configurationMapper = $this->createMock(ConfigurationMapper::class);
		$this->mappingMapper = $this->createMock(MappingMapper::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->objectService = $this->createMock(ObjectService::class);
	}

	public function testFilesAreCreatedWithBase64Decoded(): void {
		$fileService = $this->createMock(FileService::class);
		$captured = [];
		$fileService->expects($this->exactly(2))
			->method('addFile')
			->willReturnCallback(function (FileTarget $target, FileUpload $upload) use (&$captured) {
				[$name, $content, $share, $tags] = [$upload->fileName, $upload->content, $upload->share, $upload->tags];
				$captured[] = compact('name', 'content', 'share', 'tags');
				return $this->createMock(\OCP\Files\File::class);
			});

		$handler = $this->makeHandler();
		$handler->setFileService($fileService);

		$object = $this->object('uuid-1');
		$items = [
			'files' => [
				['name' => 'plain.txt', 'content' => 'hello world',                  'tags' => ['note']],
				['name' => 'b64.bin',   'content' => 'base64:' . base64_encode('binary-bytes')],
			],
		];

		$result = ['relatedFiles' => 0, 'relatedNotes' => 0, 'relatedTasks' => 0];
		$this->invokeProcess($handler, $object, $items, 1, 2, 'My Object', true, $result);

		$this->assertSame(2, $result['relatedFiles']);
		$this->assertSame('plain.txt', $captured[0]['name']);
		$this->assertSame('hello world', $captured[0]['content']);
		$this->assertSame(['note'], $captured[0]['tags']);
		// base64: prefix must be stripped + decoded.
		$this->assertSame('binary-bytes', $captured[1]['content']);
	}

	public function testNotesAreCreatedThroughNoteService(): void {
		$noteService = $this->createMock(NoteService::class);
		$captured = [];
		$noteService->expects($this->exactly(2))
			->method('createNote')
			->willReturnCallback(function (NoteDraft $draft) use (&$captured) {
				$captured[] = ['uuid' => $draft->objectUuid, 'message' => $draft->message];
				return ['id' => count($captured)];
			});

		$handler = $this->makeHandler();
		$handler->setNoteService($noteService);
		$handler->setUserSession($this->loggedInUserSession('alice'));

		$object = $this->object('uuid-7');
		$items = [
			'notes' => [
				['message' => 'first note'],
				['message' => 'second note'],
			],
		];

		$result = ['relatedFiles' => 0, 'relatedNotes' => 0, 'relatedTasks' => 0];
		$this->invokeProcess($handler, $object, $items, 1, 2, 'Object', true, $result);

		$this->assertSame(2, $result['relatedNotes']);
		$this->assertSame('uuid-7', $captured[0]['uuid']);
		$this->assertSame('first note', $captured[0]['message']);
		$this->assertSame('second note', $captured[1]['message']);
	}

	public function testTasksAreCreatedWithFullData(): void {
		$taskService = $this->createMock(ObjectCalendarTasksInterface::class);
		$captured = [];
		$taskService->expects($this->once())
			->method('createObjectTask')
			->willReturnCallback(function (ObjectRef $ref, LinkedTaskDraft $draft) use (&$captured) {
				$captured = ['r' => $ref->register, 's' => $ref->schema, 'uuid' => $ref->id, 'title' => $draft->objectTitle, 'data' => $draft->data];
				return ['id' => 'task-1'];
			});

		$handler = $this->makeHandler();
		$handler->setTaskService($taskService);
		$handler->setUserSession($this->loggedInUserSession('alice'));

		$object = $this->object('uuid-9');
		$items = [
			'tasks' => [
				[
					'summary' => 'Beoordeel bouwtekening',
					'description' => 'extra detail',
					'status' => 'in-process',
					'priority' => 5,
					'due' => '2026-05-01T09:00:00Z',
				],
			],
		];

		$result = ['relatedFiles' => 0, 'relatedNotes' => 0, 'relatedTasks' => 0];
		$this->invokeProcess($handler, $object, $items, 42, 7, 'My Title', true, $result);

		$this->assertSame(1, $result['relatedTasks']);
		$this->assertSame(42, $captured['r']);
		$this->assertSame(7, $captured['s']);
		$this->assertSame('uuid-9', $captured['uuid']);
		$this->assertSame('My Title', $captured['title']);
		$this->assertSame('Beoordeel bouwtekening', $captured['data']['summary']);
		$this->assertSame('extra detail', $captured['data']['description']);
		$this->assertSame('in-process', $captured['data']['status']);
		$this->assertSame(5, $captured['data']['priority']);
		$this->assertSame('2026-05-01T09:00:00Z', $captured['data']['due']);
	}

	public function testTaskFailureDoesNotBlockOtherTypes(): void {
		// A failing TaskService MUST NOT prevent file + note creation from
		// succeeding. The whole point of the spec's "non-fatal" rule is
		// that one missing dependency (e.g. no calendar) doesn't sink the
		// whole seed-data import.
		$fileService = $this->createMock(FileService::class);
		$noteService = $this->createMock(NoteService::class);
		$taskService = $this->createMock(ObjectCalendarTasksInterface::class);

		$fileService->expects($this->once())->method('addFile')->willReturn($this->createMock(\OCP\Files\File::class));
		$noteService->expects($this->once())->method('createNote')->willReturn(['id' => 1]);
		$taskService->expects($this->once())->method('createObjectTask')->willThrowException(new \RuntimeException('no calendar'));

		// Warning must be logged for the failed task; debug summary still runs.
		$this->logger->expects($this->atLeastOnce())->method('warning');

		$handler = $this->makeHandler();
		$handler->setFileService($fileService);
		$handler->setNoteService($noteService);
		$handler->setTaskService($taskService);
		$handler->setUserSession($this->loggedInUserSession('alice'));

		$object = $this->object('uuid-3');
		$items = [
			'files' => [['name' => 'doc.txt', 'content' => 'x']],
			'notes' => [['message' => 'm']],
			'tasks' => [['summary' => 'will throw']],
		];

		$result = ['relatedFiles' => 0, 'relatedNotes' => 0, 'relatedTasks' => 0];
		$this->invokeProcess($handler, $object, $items, 1, 1, 'X', true, $result);

		$this->assertSame(1, $result['relatedFiles']);
		$this->assertSame(1, $result['relatedNotes']);
		$this->assertSame(0, $result['relatedTasks'], 'task should not count when createObjectTask throws');
	}

	public function testTasksAndNotesSkippedWhenNoUserContextButFilesRun(): void {
		// At occ install time there's no user session. Tasks need a CalDAV
		// calendar (user-bound), and notes need a comment author — both
		// must skip with a warning. Files attach to the object's folder
		// and don't need an actor, so they still run.
		$fileService = $this->createMock(FileService::class);
		$noteService = $this->createMock(NoteService::class);
		$taskService = $this->createMock(ObjectCalendarTasksInterface::class);

		$fileService->expects($this->once())->method('addFile')->willReturn($this->createMock(\OCP\Files\File::class));
		$noteService->expects($this->never())->method('createNote');
		$taskService->expects($this->never())->method('createObjectTask');

		$handler = $this->makeHandler();
		$handler->setFileService($fileService);
		$handler->setNoteService($noteService);
		$handler->setTaskService($taskService);
		// No user session set → hasUserContext = false (driven by caller).

		$object = $this->object('uuid-4');
		$items = [
			'files' => [['name' => 'doc.txt', 'content' => 'x']],
			'notes' => [['message' => 'm']],
			'tasks' => [['summary' => 's']],
		];

		$result = ['relatedFiles' => 0, 'relatedNotes' => 0, 'relatedTasks' => 0];
		$this->invokeProcess($handler, $object, $items, 1, 1, 'X', false, $result);

		$this->assertSame(1, $result['relatedFiles']);
		$this->assertSame(0, $result['relatedNotes']);
		$this->assertSame(0, $result['relatedTasks']);
	}

	public function testServiceNotInjectedSkipsTypeSilently(): void {
		// ImportHandler must work for apps that don't seed any related
		// items — services may not be wired up. A null service is a no-op,
		// not an error.
		$handler = $this->makeHandler();
		// No service setters called.

		$object = $this->object('uuid-5');
		$items = [
			'files' => [['name' => 'doc.txt', 'content' => 'x']],
			'notes' => [['message' => 'm']],
			'tasks' => [['summary' => 's']],
		];

		$result = ['relatedFiles' => 0, 'relatedNotes' => 0, 'relatedTasks' => 0];
		$this->invokeProcess($handler, $object, $items, 1, 1, 'X', true, $result);

		$this->assertSame(0, $result['relatedFiles']);
		$this->assertSame(0, $result['relatedNotes']);
		$this->assertSame(0, $result['relatedTasks']);
	}

	public function testInvalidFileEntriesAreSkipped(): void {
		// Files without `name` or `content` must be skipped silently —
		// the seed format isn't strict-validated, so partial entries
		// shouldn't crash the importer.
		$fileService = $this->createMock(FileService::class);
		$fileService->expects($this->once())
			->method('addFile')
			->willReturn($this->createMock(\OCP\Files\File::class));

		$handler = $this->makeHandler();
		$handler->setFileService($fileService);

		$object = $this->object('uuid-6');
		$items = [
			'files' => [
				['name' => 'good.txt', 'content' => 'content'],
				['content' => 'no name'],
				['name' => 'no-content.txt'],
				['name' => 'bad-content', 'content' => null],
			],
		];

		$result = ['relatedFiles' => 0, 'relatedNotes' => 0, 'relatedTasks' => 0];
		$this->invokeProcess($handler, $object, $items, 1, 1, 'X', true, $result);

		$this->assertSame(1, $result['relatedFiles']);
	}

	public function testSpecsThatAreNotObjectsCreateNothing(): void {
		// A file, note or task spec that is a scalar or null is skipped
		// before it reaches a service; the objects next to it still run.
		$fileService = $this->createMock(FileService::class);
		$noteService = $this->createMock(NoteService::class);
		$taskService = $this->createMock(ObjectCalendarTasksInterface::class);

		$fileService->expects($this->once())->method('addFile')->willReturn($this->createMock(\OCP\Files\File::class));
		$noteService->expects($this->once())->method('createNote')->willReturn(['id' => 1]);
		$taskService->expects($this->once())->method('createObjectTask')->willReturn(['id' => 1]);

		$handler = $this->makeHandler();
		$handler->setFileService($fileService);
		$handler->setNoteService($noteService);
		$handler->setTaskService($taskService);
		$handler->setUserSession($this->loggedInUserSession('alice'));

		$object = $this->object('uuid-7');
		$items  = [
			'files' => ['doc.txt', null, ['name' => 'doc.txt', 'content' => 'x']],
			'notes' => [42, ['message' => 'm'], 'just text'],
			'tasks' => [true, ['summary' => 't']],
		];

		$result = ['relatedFiles' => 0, 'relatedNotes' => 0, 'relatedTasks' => 0];
		$this->invokeProcess($handler, $object, $items, 1, 1, 'X', true, $result);

		$this->assertSame(1, $result['relatedFiles']);
		$this->assertSame(1, $result['relatedNotes']);
		$this->assertSame(1, $result['relatedTasks']);
	}

	/**
	 * Build an ImportHandler with all required constructor deps mocked
	 * so we can exercise the related-items logic in isolation.
	 */
	private function makeHandler(): ImportHandler {
		return new ImportHandler(
			catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
				registers: $this->registerMapper,
				schemas: $this->schemaMapper,
				tables: $this->objectEntityMapper
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords(
					configurations: $this->configurationMapper,
					mappings: $this->mappingMapper,
					appConfig: $this->appConfig
				),
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(),
				objectService: $this->objectService,
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $this->logger)
			)
		);
	}

	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		return $object;
	}

	private function loggedInUserSession(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return $session;
	}

	/**
	 * Without a user, nothing is reported as skipped when there were no notes or tasks to skip.
	 */
	public function testNoUserWarningNeedsItemsToSkip(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$items = new SeedRelatedItems(logger: $logger);
		$items->useNoteService($this->createMock(NoteService::class));
		$items->useTaskService($this->createMock(ObjectCalendarTasksInterface::class));

		$result = [];
		$items->create(new SeedRelatedTarget(object: new ObjectEntity()), $result);

		$this->assertSame(['relatedFiles' => 0, 'relatedNotes' => 0, 'relatedTasks' => 0], $result);
	}

	/**
	 * @param array<string, mixed> $items
	 * @param array<string, mixed> $result
	 */
	private function invokeProcess(
		ImportHandler $handler,
		ObjectEntity $object,
		array $items,
		int $registerId,
		int $schemaId,
		string $title,
		bool $hasUserContext,
		array &$result,
	): void {
		$target = new SeedRelatedTarget(object: $object);
		$target->items = $items;
		$target->registerId = $registerId;
		$target->schemaId = $schemaId;
		$target->title = $title;
		$target->hasUserContext = $hasUserContext;
		(new \ReflectionProperty(ImportHandler::class, 'relatedItems'))->getValue($handler)->create($target, $result);
	}
}
