<?php

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\RelationsControllerFactory;
use OCA\OpenRegister\Controller\RelationsController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NoVtodoCalendarException;
use OCA\OpenRegister\Service\CalendarEventService;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\DeckCardService;
use OCA\OpenRegister\Notifications\Service\EmailService;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\TalkLinkService;
use OCA\OpenRegister\Service\TalkLinkServiceInterface;
use OCA\OpenRegister\Service\TaskService;
use OCA\OpenRegister\Tests\Unit\Support\RegistersContainerServices;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class RelationsControllerTest extends TestCase {
	use RegistersContainerServices;

	private IRequest&MockObject $request;
	private ObjectService&MockObject $objectService;
	private NoteService&MockObject $noteService;
	private TaskService&MockObject $taskService;
	private EmailService&MockObject $emailService;
	private CalendarEventService&MockObject $calendarEventService;
	private ContactService&MockObject $contactService;
	private DeckCardService&MockObject $deckCardService;
	private LoggerInterface&MockObject $logger;
	private RelationsController $controller;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->noteService = $this->createMock(NoteService::class);
		$this->taskService = $this->createMock(TaskService::class);
		$this->emailService = $this->createMock(EmailService::class);
		$this->calendarEventService = $this->createMock(CalendarEventService::class);
		$this->contactService = $this->createMock(ContactService::class);
		$this->deckCardService = $this->createMock(DeckCardService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->controller = RelationsControllerFactory::create(
			'openregister',
			$this->request,
			$this->objectService,
			$this->noteService,
			$this->taskService,
			$this->emailService,
			$this->calendarEventService,
			$this->contactService,
			$this->deckCardService,
			$this->logger,
			$this->containerMock()
		);
	}

	private function setupObject(string $uuid = 'abc-123'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$this->objectService->method('getObject')->willReturn($object);
		return $object;
	}

	public function testIndexReturnsAllRelationTypes(): void {
		$this->setupObject();
		$this->request->method('getParams')->willReturn([]);

		$this->noteService->method('getNotesForObject')->willReturn([['id' => 1, 'message' => 'Note']]);
		$this->taskService->method('getTasksForObject')->willReturn([]);
		$this->emailService->method('isMailAvailable')->willReturn(true);
		$this->emailService->method('getEmailsForObject')->willReturn(['results' => [], 'total' => 0]);
		$this->calendarEventService->method('getEventsForObject')->willReturn([]);
		$this->contactService->method('getContactsForObject')->willReturn(['results' => [], 'total' => 0]);
		$this->deckCardService->method('isDeckAvailable')->willReturn(true);
		$this->deckCardService->method('getCardsForObject')->willReturn(['results' => [], 'total' => 0]);

		$response = $this->controller->index('1', '2', 'abc-123');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$data = $response->getData();
		$this->assertArrayHasKey('notes', $data);
		$this->assertArrayHasKey('tasks', $data);
		$this->assertArrayHasKey('emails', $data);
		$this->assertArrayHasKey('events', $data);
		$this->assertArrayHasKey('contacts', $data);
		$this->assertArrayHasKey('deck', $data);
	}

	public function testIndexOmitsMailWhenNotAvailable(): void {
		$this->setupObject();
		$this->request->method('getParams')->willReturn([]);

		$this->noteService->method('getNotesForObject')->willReturn([]);
		$this->taskService->method('getTasksForObject')->willReturn([]);
		$this->emailService->method('isMailAvailable')->willReturn(false);
		$this->calendarEventService->method('getEventsForObject')->willReturn([]);
		$this->contactService->method('getContactsForObject')->willReturn(['results' => [], 'total' => 0]);
		$this->deckCardService->method('isDeckAvailable')->willReturn(false);

		$response = $this->controller->index('1', '2', 'abc-123');

		$data = $response->getData();
		$this->assertArrayNotHasKey('emails', $data);
		$this->assertArrayNotHasKey('deck', $data);
		$this->assertArrayHasKey('notes', $data);
	}

	public function testIndexFiltersTypes(): void {
		$this->setupObject();
		$this->request->method('getParams')->willReturn(['types' => 'emails,contacts']);

		$this->emailService->method('isMailAvailable')->willReturn(true);
		$this->emailService->method('getEmailsForObject')->willReturn(['results' => [], 'total' => 0]);
		$this->contactService->method('getContactsForObject')->willReturn(['results' => [], 'total' => 0]);

		$response = $this->controller->index('1', '2', 'abc-123');

		$data = $response->getData();
		$this->assertArrayHasKey('emails', $data);
		$this->assertArrayHasKey('contacts', $data);
		$this->assertArrayNotHasKey('notes', $data);
		$this->assertArrayNotHasKey('tasks', $data);
	}

	public function testIndexReturns404WhenObjectNotFound(): void {
		$this->objectService->method('getObject')->willReturn(null);
		$this->request->method('getParams')->willReturn([]);

		$response = $this->controller->index('1', '2', 'nonexistent');

		$this->assertSame(404, $response->getStatus());
	}

	/**
	 * A slug two objects of the register and schema hold answers 409 like the other
	 * identifier routes (#4037), not a 500 with the exception text, and gathers nothing.
	 */
	public function testIndexReturns409ForAnAmbiguousIdentifier(): void {
		$this->objectService->method('getObject')->willThrowException(
			new MultipleObjectsReturnedException('Identifier "dubbel" matches more than one object')
		);
		$this->request->method('getParams')->willReturn([]);
		$this->noteService->expects($this->never())->method('getNotesForObject');

		$response = $this->controller->index('28', '68', 'dubbel');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('ambiguous-identifier', $response->getData()['error']);
		$this->assertSame('Identifier "dubbel" matches more than one object in this register and schema', $response->getData()['message'], 'the body names no uuid');
	}

	/**
	 * A per-type failure must be logged via the injected logger AND surfaced
	 * in the response under the `_errors` metadata key — the previous
	 * behavior was to silently swallow the exception (no log, no error key).
	 */
	public function testPerTypeFailureIsLoggedAndSurfacedInErrorsKey(): void {
		$this->setupObject();
		$this->request->method('getParams')->willReturn([]);

		$boom = new RuntimeException('notes backend exploded');
		$this->noteService->method('getNotesForObject')->willThrowException($boom);
		$this->taskService->method('getTasksForObject')->willReturn([]);
		$this->emailService->method('isMailAvailable')->willReturn(false);
		$this->calendarEventService->method('getEventsForObject')->willReturn([]);
		$this->contactService->method('getContactsForObject')->willReturn(['results' => [], 'total' => 0]);
		$this->deckCardService->method('isDeckAvailable')->willReturn(false);

		$this->logger->expects($this->once())
			->method('error')
			->with(
				$this->stringContains('gatherRelations'),
				$this->callback(function (array $context) use ($boom): bool {
					return ($context['type'] ?? null) === 'notes'
						&& ($context['uuid'] ?? null) === 'abc-123'
						&& ($context['error'] ?? null) === 'notes backend exploded'
						&& ($context['exception'] ?? null) === $boom;
				})
			);

		$response = $this->controller->index('1', '2', 'abc-123');
		$data = $response->getData();

		$this->assertArrayNotHasKey('notes', $data, 'failed type must be omitted from the success envelope');
		$this->assertArrayHasKey('_errors', $data, 'partial-failure indicator must be present');
		$this->assertArrayHasKey('notes', $data['_errors']);
		$this->assertSame('notes backend exploded', $data['_errors']['notes']['message']);
		$this->assertSame(RuntimeException::class, $data['_errors']['notes']['exception']);
		// Other successful types must still aggregate.
		$this->assertArrayHasKey('tasks', $data);
		$this->assertArrayHasKey('events', $data);
		$this->assertArrayHasKey('contacts', $data);
	}

	/**
	 * When all per-type lookups succeed the response must NOT include an
	 * `_errors` key — backwards compatibility with consumers that walk
	 * the envelope's top-level keys.
	 */
	/**
	 * A user without a VTODO calendar has no tasks; that is a normal state,
	 * not a failure (openregister#4165). Before, every object card such a
	 * user opened logged a level-3 error and put `tasks` under `_errors`.
	 */
	public function testMissingVtodoCalendarIsNoTasksNotAnError(): void {
		$this->setupObject();
		$this->request->method('getParams')->willReturn(['types' => 'notes,tasks']);

		$this->noteService->method('getNotesForObject')->willReturn([]);
		$this->taskService->method('getTasksForObject')
			->willThrowException(new NoVtodoCalendarException(userId: 'colleague'));

		$this->logger->expects($this->never())->method('error');
		$this->logger->expects($this->never())->method('warning');

		$data = $this->controller->index('1', '2', 'abc-123')->getData();

		$this->assertSame(['results' => [], 'total' => 0], ($data['tasks'] ?? null));
		$this->assertArrayNotHasKey('_errors', $data, 'unexpected partial failures: ' . json_encode(($data['_errors'] ?? [])));
	}

	public function testSuccessfulAggregationOmitsErrorsKey(): void {
		$this->setupObject();

		// Scope the request to the types this test actually stubs. Unfiltered,
		// `gatherRelations()` also walks LEAF_INTEGRATIONS, resolved through the
		// injected container; the container mock answers null for anything not
		// registered, and a null service is skipped. Filtering keeps the
		// assertion honest: it proves that a fully successful aggregation
		// carries no `_errors` key over exactly the providers this test
		// controls. The leaf path is covered by testLeafIntegrationIsResolvedThroughTheContainer.
		$this->request->method('getParams')->willReturn([
			'types' => 'notes,tasks,emails,events,contacts,deck',
		]);

		$this->noteService->method('getNotesForObject')->willReturn([]);
		$this->taskService->method('getTasksForObject')->willReturn([]);
		$this->emailService->method('isMailAvailable')->willReturn(true);
		$this->emailService->method('getEmailsForObject')->willReturn(['results' => [], 'total' => 0]);
		$this->calendarEventService->method('getEventsForObject')->willReturn([]);
		$this->contactService->method('getContactsForObject')->willReturn(['results' => [], 'total' => 0]);
		$this->deckCardService->method('isDeckAvailable')->willReturn(true);
		$this->deckCardService->method('getCardsForObject')->willReturn(['results' => [], 'total' => 0]);

		$this->logger->expects($this->never())->method('error');

		$response = $this->controller->index('1', '2', 'abc-123');
		$data = $response->getData();

		// Name the offenders. A bare "array has the key '_errors'" failure says
		// that SOMETHING partially failed but not what, and the usual cause is a
		// provider added to the controller since this test was written and never
		// stubbed here — which is a fixture gap, not a regression. Printing the
		// map turns a ten-minute bisect into a one-line read.
		$this->assertArrayNotHasKey(
			'_errors',
			$data,
			'unexpected partial failures: ' . json_encode(($data['_errors'] ?? []))
		);
	}

	/**
	 * A pluggable leaf link service is resolved through the injected container,
	 * probed for availability and aggregated under its response key.
	 */
	public function testLeafIntegrationIsResolvedThroughTheContainer(): void {
		$this->setupObject();
		$this->request->method('getParams')->willReturn(['types' => 'talk']);

		$talk = $this->createMock(TalkLinkService::class);
		$talk->method('isTalkAvailable')->willReturn(true);
		$talk->expects($this->once())
			->method('getLinkedRooms')
			->with('abc-123')
			->willReturn([['token' => 'room-1', 'name' => 'Case room']]);
		$this->registerService(TalkLinkServiceInterface::class, fn () => $talk);

		$response = $this->controller->index('1', '2', 'abc-123');
		$data = $response->getData();

		$this->assertSame(1, $data['talk']['total']);
		$this->assertSame('room-1', $data['talk']['results'][0]['token']);
		$this->assertArrayNotHasKey('_errors', $data);
	}

	/**
	 * A leaf whose app reports itself unavailable is skipped silently.
	 */
	public function testUnavailableLeafIntegrationIsSkipped(): void {
		$this->setupObject();
		$this->request->method('getParams')->willReturn(['types' => 'talk']);

		$talk = $this->createMock(TalkLinkService::class);
		$talk->method('isTalkAvailable')->willReturn(false);
		$talk->expects($this->never())->method('getLinkedRooms');
		$this->registerService(TalkLinkServiceInterface::class, fn () => $talk);

		$data = $this->controller->index('1', '2', 'abc-123')->getData();

		$this->assertArrayNotHasKey('talk', $data);
		$this->assertArrayNotHasKey('_errors', $data);
	}

	/**
	 * Regression test for the naive `rtrim($type, 's')` singularisation in
	 * RelationsTimeline::build(). The previous implementation worked by accident for the
	 * current key set but silently mangled any future key whose singular form
	 * ends in 's' (e.g. `news`, `address`). The new explicit map guarantees
	 * the documented mapping notes→note, tasks→task, emails→email,
	 * events→event, contacts→contact, deck→deck.
	 *
	 * @return void
	 */
	public function testTimelineViewSetsSingularTypeForEachItem(): void {
		$this->setupObject();
		$this->request->method('getParams')->willReturn(['view' => 'timeline']);

		$this->noteService->method('getNotesForObject')->willReturn([
			['id' => 1, 'message' => 'Note A', 'createdAt' => '2026-05-24T10:00:00Z'],
		]);
		$this->taskService->method('getTasksForObject')->willReturn([
			['id' => 2, 'title' => 'Task A', 'createdAt' => '2026-05-24T11:00:00Z'],
		]);
		$this->emailService->method('isMailAvailable')->willReturn(true);
		$this->emailService->method('getEmailsForObject')->willReturn([
			'results' => [
				['id' => 3, 'subject' => 'Email A', 'date' => '2026-05-24T12:00:00Z'],
			],
			'total' => 1,
		]);
		$this->calendarEventService->method('getEventsForObject')->willReturn([
			['id' => 4, 'summary' => 'Event A', 'dtstart' => '2026-05-24T13:00:00Z'],
		]);
		$this->contactService->method('getContactsForObject')->willReturn([
			'results' => [
				['id' => 5, 'displayName' => 'Contact A', 'linkedAt' => '2026-05-24T14:00:00Z'],
			],
			'total' => 1,
		]);
		$this->deckCardService->method('isDeckAvailable')->willReturn(true);
		$this->deckCardService->method('getCardsForObject')->willReturn([
			'results' => [
				['id' => 6, 'title' => 'Card A', 'createdAt' => '2026-05-24T15:00:00Z'],
			],
			'total' => 1,
		]);

		$response = $this->controller->index('1', '2', 'abc-123');
		$timeline = $response->getData();

		$this->assertIsArray($timeline);
		$this->assertCount(6, $timeline);

		// Index timeline items by their original id so order-independent.
		$typeById = [];
		foreach ($timeline as $entry) {
			$typeById[$entry['id']] = $entry['type'];
		}

		$this->assertSame('note', $typeById[1]);
		$this->assertSame('task', $typeById[2]);
		$this->assertSame('email', $typeById[3]);
		$this->assertSame('event', $typeById[4]);
		$this->assertSame('contact', $typeById[5]);
		// Deck stays singular - the old rtrim() left it as 'deck', and the new
		// explicit map continues to do so. This pins that contract.
		$this->assertSame('deck', $typeById[6]);
	}
}
