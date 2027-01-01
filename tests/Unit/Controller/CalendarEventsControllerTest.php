<?php

/**
 * Unit tests for CalendarEventsController Tier-2 endpoints.
 *
 * Covers:
 *  - POST  /events/link            → CalendarLinkService::linkEvent
 *  - DELETE /events/{uid}/link     → CalendarLinkService::unlinkEvent
 *  - GET   /integrations/calendar/calendars
 *  - GET   /integrations/calendar/calendars/{uri}/events
 *  - POST  /events  (createAndLinkEvent — link mirror)
 *  - DELETE /events/{eventId} (destroy — legacy + link cleanup)
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\CalendarEventsController;
use OCA\OpenRegister\Db\CalendarLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CalendarEventKey;
use OCA\OpenRegister\Service\CalendarEventService;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\CalendarLinkService;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CalendarPickerWindow;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\CalendarEventsControllerFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Tests\Unit\Service\Object\PermissionAskArgs;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class CalendarEventsControllerTest extends TestCase {
	private CalendarEventService&MockObject $calendarEventService;
	private CalendarLinkService&MockObject $calendarLinkService;
	private ObjectService&MockObject $objectService;
	private IRequest&MockObject $request;
	private CalendarEventsController $controller;

	/**
	 * Test object UUID.
	 *
	 * @var string
	 */
	private const OBJ_UUID = 'obj-uuid-1';

	private bool $mayUpdate = true;

	/** @var array<int, string> The actions the permission handler was asked about. */
	private array $askedActions = [];

	protected function setUp(): void {
		$this->calendarEventService = $this->createMock(CalendarEventService::class);
		$this->calendarLinkService = $this->createMock(CalendarLinkService::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->request = $this->createMock(IRequest::class);

		$this->objectService->method('getCurrentSchemaEntity')->willReturn(new Schema());
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('hasPermission')->willReturnCallback(PermissionAskArgs::spread(
			function (Schema $schema, string $action): bool {
				$this->askedActions[] = $action;
				return $action === 'update' ? $this->mayUpdate : true;
			}
		));

		$this->controller = CalendarEventsControllerFactory::create(
			'openregister',
			$this->request,
			$this->calendarEventService,
			$this->calendarLinkService,
			$this->objectService,
			$permissions,
		);

		// ObjectEntity uses __call magic via the Nextcloud Entity base
		// class, so PHPUnit's mock generator can't stub setters. Use a
		// real entity with concrete values instead.
		$object = new ObjectEntity();
		$object->setUuid(self::OBJ_UUID);
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setName('Object title');

		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setObject')->willReturnSelf();
		$this->objectService->method('getObject')->willReturn($object);
	}

	private function buildLink(): CalendarLink {
		$link = new CalendarLink();
		$link->setObjectUuid(self::OBJ_UUID);
		$link->setEventUid('ev-uid-1');
		$link->setEventUri('event.ics');
		$link->setCalendarUri('personal');
		$link->setCalendarId(7);
		$link->setSummary('Kickoff');
		return $link;
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function writes(): array {
		return ['create' => ['create'], 'link' => ['link'], 'unlink' => ['unlink'], 'destroy' => ['destroy']];
	}

	#[DataProvider('writes')]
	public function testEveryWriteNeedsTheObjectUpdateRight(string $write): void {
		$this->mayUpdate = false;
		$this->calendarLinkService->expects($this->never())->method('createLinkedEvent');
		$this->calendarLinkService->expects($this->never())->method('unlinkEvent');
		$this->calendarEventService->expects($this->never())->method('deleteEvent');

		$response = match ($write) {
			'create' => $this->controller->create('r', 's', 'i'),
			'link' => $this->controller->link('r', 's', 'i'),
			'unlink' => $this->controller->unlink('r', 's', 'i', 'uid'),
			'destroy' => $this->controller->destroy('r', 's', 'i', 'event.ics'),
		};

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['update'], $this->askedActions);
	}

	public function testDestroyInACalendarOfSomebodyElseIsNotFound(): void {
		$this->calendarLinkService->method('getLinkedEvents')->willReturn([['id' => 'event.ics', 'calendarId' => 7, 'uid' => 'u']]);
		$this->calendarEventService->method('deleteEvent')->willThrowException(new \Exception('Calendar event not found', 404));
		$this->calendarLinkService->expects($this->never())->method('unlinkEvent');

		$this->assertSame(404, $this->controller->destroy('r', 's', 'i', 'event.ics')->getStatus());
	}

	public function testLinkRequiresPayload(): void {
		$this->request->method('getParams')->willReturn([]);
		$response = $this->controller->link('r', 's', 'id');
		$this->assertSame(400, $response->getStatus());
	}

	public function testLinkDelegatesToService(): void {
		$this->request->method('getParams')->willReturn([
			'calendarUri' => 'personal',
			'eventUid' => 'ev-uid-1',
		]);
		$this->calendarLinkService->expects($this->once())
			->method('linkLocatedEvent')
			->with((new LinkTarget(objectUuid: self::OBJ_UUID, registerId: 1))->inSchema(schemaId: 2), new CalendarEventKey(calendarUri: 'personal', eventUid: 'ev-uid-1'))
			->willReturn($this->buildLink());

		$response = $this->controller->link('r', 's', 'id');
		$this->assertSame(201, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('ev-uid-1', $data['uid']);
	}

	public function testUnlinkDelegatesToService(): void {
		$this->calendarLinkService->expects($this->once())
			->method('unlinkEvent')
			->with(self::OBJ_UUID, 'ev-uid-1');

		$response = $this->controller->unlink('r', 's', 'id', 'ev-uid-1');
		$this->assertSame(200, $response->getStatus());
		$this->assertTrue($response->getData()['success']);
	}

	public function testCreateMirrorsViaLinkService(): void {
		$this->request->method('getParams')->willReturn(['summary' => 'New meeting']);
		$this->calendarLinkService->expects($this->once())
			->method('createLinkedEvent')
			->with((new LinkTarget(objectUuid: self::OBJ_UUID, registerId: 1))->inSchema(schemaId: 2), $this->callback(function ($data) {
				$this->assertSame('New meeting', $data['summary']);
				$this->assertSame('Object title', $data['objectTitle']);
				return true;
			}))
			->willReturn($this->buildLink());

		$response = $this->controller->create('r', 's', 'id');
		$this->assertSame(201, $response->getStatus());
	}

	public function testListCalendarsDelegates(): void {
		$this->calendarLinkService->expects($this->once())
			->method('getAvailableCalendars')
			->willReturn([
				['id' => 7, 'uri' => 'personal', 'displayName' => 'Personal', 'color' => null],
			]);

		$response = $this->controller->listCalendars();
		$this->assertSame(200, $response->getStatus());
		$this->assertCount(1, $response->getData()['results']);
	}

	public function testListCalendarEventsHonoursDefaults(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->calendarLinkService->expects($this->once())
			->method('getEventsForCalendar')
			->with('personal', $this->callback(static fn (CalendarPickerWindow $window): bool => $window->limit === 100 && $window->after instanceof \DateTimeInterface))
			->willReturn([
				['uid' => 'ev-1', 'summary' => 'S', 'calendarUri' => 'personal'],
			]);

		$response = $this->controller->listCalendarEvents('personal');
		$this->assertSame(200, $response->getStatus());
		$this->assertCount(1, $response->getData()['results']);
	}

	/**
	 * DELETE means delete.
	 *
	 * This test previously asserted `unlinkEvent`, which is what the controller
	 * called, and so it locked the defect in place: unlink strips the
	 * X-OPENREGISTER-* properties and leaves the meeting on the user's calendar,
	 * so "Delete meeting" and "Unlink" did the same thing and both answered
	 * `{"success": true}`. Cancelling a hearing left the hearing in everyone's
	 * calendar while the case confirmed it had gone.
	 *
	 * The link row is still cleaned up: that half was always right.
	 */
	public function testDestroyDeletesTheEventAndCleansTheLink(): void {
		$this->calendarLinkService->method('getLinkedEvents')->willReturn([
			['id' => 'event.ics', 'uid' => 'ev-uid-1', 'calendarId' => '7'],
		]);
		$this->calendarEventService->expects($this->once())
			->method('deleteEvent')
			->with('7', 'event.ics');
		$this->calendarEventService->expects($this->never())
			->method('unlinkEvent');
		$this->calendarLinkService->expects($this->once())
			->method('unlinkEvent')
			->with(self::OBJ_UUID, 'ev-uid-1');

		$response = $this->controller->destroy('r', 's', 'id', 'event.ics');
		$this->assertSame(200, $response->getStatus());
	}

	public function testIndexListsTheLinkedEventsWithTheirCount(): void {
		$this->calendarLinkService->expects($this->once())->method('getLinkedEvents')->with(self::OBJ_UUID)
			->willReturn([['uid' => 'e-1'], ['uid' => 'e-2']]);

		$response = $this->controller->index('1', '2', self::OBJ_UUID);
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [['uid' => 'e-1'], ['uid' => 'e-2']], 'total' => 2], $response->getData());
	}

	public function testIndexOfAnObjectThatDoesNotExistIs404(): void {
		$this->calendarLinkService->method('getLinkedEvents')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('gone'));

		$response = $this->controller->index('1', '2', self::OBJ_UUID);
		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}
}
