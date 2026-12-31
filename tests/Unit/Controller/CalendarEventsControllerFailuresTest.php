<?php

/**
 * What CalendarEventsController answers when the object, the event or a service fails.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\CalendarEventsController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\CalendarLinkServiceInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Tests\Unit\Controller\Support\CalendarEventsControllerFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Controller\CalendarEventsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CalendarEventsControllerServices::class)]
#[UsesTrait(\OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\CalendarPickerWindow::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CalendarEventsControllerFailuresTest extends TestCase {

	/**
	 * The object's calendar links.
	 *
	 * @var CalendarLinkServiceInterface&MockObject
	 */
	private CalendarLinkServiceInterface&MockObject $links;

	/**
	 * The calendar event writer.
	 *
	 * @var ObjectCalendarEventsInterface&MockObject
	 */
	private ObjectCalendarEventsInterface&MockObject $events;

	/**
	 * Resolves the route's object.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The request parameters.
	 *
	 * @var array<string,mixed>
	 */
	private array $params = [];

	protected function setUp(): void {
		parent::setUp();
		$this->links   = $this->createMock(CalendarLinkServiceInterface::class);
		$this->events  = $this->createMock(ObjectCalendarEventsInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('getCurrentSchemaEntity')->willReturn(new Schema());
	}

	public function testListingTheEventsOfAnUnresolvedObjectIsNotFound(): void {
		$this->objects->method('getObject')->willReturn(null);
		$this->links->expects($this->never())->method('getLinkedEvents');

		$response = $this->controller()->index('r', 's', 'gone');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}

	public function testAFailingListingIsAnUnexpectedError(): void {
		$this->objects->method('getObject')->willReturn($this->object());
		$this->links->method('getLinkedEvents')->willThrowException(new RuntimeException('caldav down'));

		$response = $this->controller()->index('r', 's', 'o-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertStringNotContainsString('caldav down', (string)json_encode($response->getData()));
	}

	public function testWritingOnAMissingObjectIsNotFound(): void {
		$this->objects->method('getObject')->willThrowException(new DoesNotExistException('gone'));

		$response = $this->controller()->create('r', 's', 'gone');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}

	public function testWritingOnAnUnresolvedObjectIsNotFound(): void {
		$this->objects->method('getObject')->willReturn(null);
		$this->links->expects($this->never())->method('createLinkedEvent');

		$response = $this->controller()->create('r', 's', 'gone');

		$this->assertSame(404, $response->getStatus());
	}

	public function testAFailingWriteIsABadRequestWithItsMessage(): void {
		$this->params = ['summary' => 'Kickoff'];
		$this->objects->method('getObject')->willReturn($this->object());
		$this->links->method('createLinkedEvent')->willThrowException(new RuntimeException('No writable calendar'));

		$response = $this->controller()->create('r', 's', 'o-1');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'No writable calendar'], $response->getData());
	}

	public function testAnEventWithoutASummaryIsRefused(): void {
		$this->params = ['summary' => ''];
		$this->objects->method('getObject')->willReturn($this->object());
		$this->links->expects($this->never())->method('createLinkedEvent');

		$response = $this->controller()->create('r', 's', 'o-1');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Event summary is required'], $response->getData());
	}

	public function testDeletingOnAMissingObjectIsNotFound(): void {
		$this->objects->method('getObject')->willThrowException(new DoesNotExistException('gone'));
		$this->events->expects($this->never())->method('deleteEvent');

		$response = $this->controller()->destroy('r', 's', 'gone', 'event.ics');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}

	public function testDeletingAnEventTheObjectDoesNotLinkIsNotFound(): void {
		$this->objects->method('getObject')->willReturn($this->object());
		$this->links->method('getLinkedEvents')->willReturn([['id' => 'other.ics', 'calendarId' => 7, 'uid' => 'u-2']]);
		$this->events->expects($this->never())->method('deleteEvent');

		$response = $this->controller()->destroy('r', 's', 'o-1', 'event.ics');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Event not found'], $response->getData());
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$object->setRegister('1');
		$object->setSchema('2');

		return $object;
	}

	private function controller(): CalendarEventsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturnCallback(fn (): array => $this->params);
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('hasPermission')->willReturn(true);

		return CalendarEventsControllerFactory::create(
			'openregister',
			$request,
			$this->events,
			$this->links,
			$this->objects,
			$permissions,
			new NullLogger(),
		);
	}
}
