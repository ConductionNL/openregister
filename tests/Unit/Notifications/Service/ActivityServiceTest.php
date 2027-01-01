<?php

/**
 * ActivityService Unit Test
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCA\OpenRegister\Notifications\Service\ActivityService;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCP\Activity\IEvent;
use OCP\Activity\IManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ActivityService.
 */
class ActivityServiceTest extends TestCase {
	/** @var IManager&MockObject */
	private IManager $activityManager;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	/** @var IURLGenerator&MockObject */
	private IURLGenerator $urlGenerator;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private ActivityService $service;

	protected function setUp(): void {
		parent::setUp();
		$this->activityManager = $this->createMock(IManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new ActivityService($this->activityManager, $this->userSession, new \OCA\OpenRegister\Notifications\Service\ActivityEntries(new \OCA\OpenRegister\Notifications\Service\ObjectDeepLinks($this->urlGenerator), $this->logger), $this->logger);
	}

	/**
	 * Create a mock user that returns the given UID.
	 */
	private function mockUser(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	/**
	 * Create a mock IEvent that records setters via fluent interface.
	 */
	private function mockEvent(): IEvent {
		$event = $this->createMock(IEvent::class);
		$event->method('setApp')->willReturnSelf();
		$event->method('setType')->willReturnSelf();
		$event->method('setAuthor')->willReturnSelf();
		$event->method('setTimestamp')->willReturnSelf();
		$event->method('setSubject')->willReturnSelf();
		$event->method('setObject')->willReturnSelf();
		$event->method('setAffectedUser')->willReturnSelf();
		$event->method('setLink')->willReturnSelf();
		return $event;
	}

	/**
	 * Create a real ObjectEntity with given properties.
	 * Uses Entity __call magic which maps to protected properties.
	 */
	private function createObjectEntity(
		?string $name = 'Test Object',
		?string $uuid = 'abc-123',
		?string $register = '5',
		?string $schema = '12',
		?string $owner = null,
	): ObjectEntity {
		$obj = new ObjectEntity();
		$obj->setName($name);
		$obj->setUuid($uuid);
		$obj->setRegister($register);
		$obj->setSchema($schema);
		if ($owner !== null) {
			$obj->setOwner($owner);
		}
		return $obj;
	}

	/**
	 * Create a real Register entity.
	 */
	private function createRegister(
		?string $title = 'Test Register',
		?string $uuid = 'reg-123',
		?string $owner = null,
	): Register {
		$reg = new Register();
		$reg->setTitle($title);
		$reg->setUuid($uuid);
		if ($owner !== null) {
			$reg->setOwner($owner);
		}
		return $reg;
	}

	/**
	 * Create a real Schema entity.
	 */
	private function createSchema(
		?string $title = 'Test Schema',
		?string $uuid = 'sch-123',
		?string $owner = null,
	): Schema {
		$sch = new Schema();
		$sch->setTitle($title);
		$sch->setUuid($uuid);
		if ($owner !== null) {
			$sch->setOwner($owner);
		}
		return $sch;
	}

	/**
	 * Test: publishObjectCreated publishes an event with correct subject and type.
	 */
	public function testPublishObjectCreatedPublishesEvent(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser('admin'));
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$event = $this->mockEvent();
		$event->expects($this->once())->method('setApp')->with('openregister');
		$event->expects($this->once())->method('setType')->with('openregister_objects');
		$event->expects($this->once())->method('setSubject')->with('object_created', ['title' => 'Test Object']);
		$event->expects($this->once())->method('setAuthor')->with('admin');
		$event->expects($this->once())->method('setAffectedUser')->with('admin');

		$this->activityManager->method('generateEvent')->willReturn($event);
		$this->activityManager->expects($this->once())->method('publish')->with($event);

		$this->service->publishObjectCreated($this->createObjectEntity());
	}

	/**
	 * Test: publishRegisterCreated publishes event with register type.
	 */
	public function testPublishRegisterCreatedPublishesEvent(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser('admin'));
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$event = $this->mockEvent();
		$event->expects($this->once())->method('setType')->with('openregister_registers');
		$event->expects($this->once())->method('setSubject')->with('register_created', ['title' => 'Test Register']);

		$this->activityManager->method('generateEvent')->willReturn($event);
		$this->activityManager->expects($this->once())->method('publish');

		$this->service->publishRegisterCreated($this->createRegister());
	}

	/**
	 * Test: publishSchemaDeleted publishes event with empty link.
	 */
	public function testPublishSchemaDeletedPublishesEventWithEmptyLink(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser('admin'));

		$event = $this->mockEvent();
		$event->expects($this->once())->method('setSubject')->with('schema_deleted', ['title' => 'Test Schema']);
		$event->expects($this->never())->method('setLink');

		$this->activityManager->method('generateEvent')->willReturn($event);
		$this->activityManager->expects($this->once())->method('publish');

		$this->service->publishSchemaDeleted($this->createSchema());
	}

	/**
	 * Test: When object owner differs from author, two events are published (dual-notification).
	 */
	public function testDualNotificationWhenOwnerDiffersFromAuthor(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser('editor'));
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$event = $this->mockEvent();
		$this->activityManager->method('generateEvent')->willReturn($event);
		// Expect exactly 2 publishes: one for editor, one for owner1.
		$this->activityManager->expects($this->exactly(2))->method('publish');

		$object = $this->createObjectEntity(owner: 'owner1');
		$this->service->publishObjectUpdated($object);
	}

	/**
	 * The actor sees their own action and the owner is told of it: two events, one per recipient, authored by the actor.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#scenario-object-owner-receives-notification-when-another-user-modifies-their-object
	 */
	public function testTheActorAndTheOwnerEachGetTheirOwnEvent(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser('editor'));
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$affected = [];
		$authors  = [];
		$subjects = [];
		$event    = $this->createMock(IEvent::class);
		foreach (['setApp', 'setType', 'setTimestamp', 'setObject', 'setLink'] as $setter) {
			$event->method($setter)->willReturnSelf();
		}

		$event->method('setAuthor')->willReturnCallback(function (string $a) use (&$authors, $event) {
			$authors[] = $a;
			return $event;
		});
		$event->method('setAffectedUser')->willReturnCallback(function (string $u) use (&$affected, $event) {
			$affected[] = $u;
			return $event;
		});
		$event->method('setSubject')->willReturnCallback(function (string $subject) use (&$subjects, $event) {
			$subjects[] = $subject;
			return $event;
		});
		$this->activityManager->method('generateEvent')->willReturn($event);
		$this->activityManager->expects($this->exactly(2))->method('publish');

		$this->service->publishObjectUpdated($this->createObjectEntity(owner: 'owner1'));

		$this->assertSame(['editor', 'owner1'], $affected);
		$this->assertSame(['editor', 'editor'], $authors);
		$this->assertSame(['object_updated', 'object_updated'], $subjects);
	}//end testTheActorAndTheOwnerEachGetTheirOwnEvent()

	/**
	 * Test: When IManager::publish() throws, the exception is caught and logged.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#scenario-activity-publishing-failure-does-not-break-object-operations
	 */
	public function testExceptionIsCaughtAndLogged(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser('admin'));
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$event = $this->mockEvent();
		$this->activityManager->method('generateEvent')->willReturn($event);
		$this->activityManager->method('publish')->willThrowException(new \RuntimeException('Activity DB error'));

		$this->logger->expects($this->once())->method('error');

		// Should NOT throw.
		$this->service->publishObjectCreated($this->createObjectEntity());
	}

	/**
	 * Test: System context (no user session) with owner falls back to owner as affected user.
	 */
	public function testSystemContextFallsBackToOwner(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$event = $this->mockEvent();
		$event->expects($this->once())->method('setAuthor')->with('');
		$event->expects($this->once())->method('setAffectedUser')->with('system-owner');

		$this->activityManager->method('generateEvent')->willReturn($event);
		$this->activityManager->expects($this->once())->method('publish');

		$object = $this->createObjectEntity(owner: 'system-owner');
		$this->service->publishObjectCreated($object);
	}

	/**
	 * Test: System context with no owner skips publishing entirely.
	 */
	public function testSystemContextNoOwnerSkipsPublishing(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->activityManager->expects($this->never())->method('publish');

		$object = $this->createObjectEntity(owner: null);
		$this->service->publishObjectCreated($object);
	}

	/**
	 * Test: All 9 publish methods exist and are callable.
	 */
	public function testAllNinePublishMethodsExist(): void {
		$methods = [
			'publishObjectCreated', 'publishObjectUpdated', 'publishObjectDeleted',
			'publishRegisterCreated', 'publishRegisterUpdated', 'publishRegisterDeleted',
			'publishSchemaCreated', 'publishSchemaUpdated', 'publishSchemaDeleted',
		];

		foreach ($methods as $method) {
			$this->assertTrue(
				method_exists($this->service, $method),
				"Method $method should exist on ActivityService"
			);
		}
	}
	/**
	 * Test: an object update activity carries the schema title.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-an-object-activity-names-the-schema-and-the-object
	 */
	public function testPublishObjectUpdatedCarriesSchemaTitle(): void {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->expects($this->once())
			->method('find')
			->with('12', $this->anything(), false, false)
			->willReturn($this->createSchema(title: 'Client'));

		$service = new ActivityService($this->activityManager, $this->userSession, new \OCA\OpenRegister\Notifications\Service\ActivityEntries(new \OCA\OpenRegister\Notifications\Service\ObjectDeepLinks($this->urlGenerator), $this->logger, $schemaMapper), $this->logger);
		$this->userSession->method('getUser')->willReturn($this->mockUser('admin'));
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$event = $this->mockEvent();
		$event->expects($this->once())
			->method('setSubject')
			->with('object_updated', ['title' => 'Gemeente Demo', 'schema' => 'Client']);
		$this->activityManager->method('generateEvent')->willReturn($event);

		$service->publishObjectUpdated($this->createObjectEntity(name: 'Gemeente Demo'));
	}

	/**
	 * Test: a schema that does not resolve leaves the title-only parameters and still publishes.
	 */
	public function testPublishObjectUpdatedWithoutResolvableSchemaStillPublishes(): void {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$service = new ActivityService($this->activityManager, $this->userSession, new \OCA\OpenRegister\Notifications\Service\ActivityEntries(new \OCA\OpenRegister\Notifications\Service\ObjectDeepLinks($this->urlGenerator), $this->logger, $schemaMapper), $this->logger);
		$this->userSession->method('getUser')->willReturn($this->mockUser('admin'));
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$event = $this->mockEvent();
		$event->expects($this->once())->method('setSubject')->with('object_updated', ['title' => 'Gemeente Demo']);
		$this->activityManager->method('generateEvent')->willReturn($event);
		$this->activityManager->expects($this->once())->method('publish');

		$service->publishObjectUpdated($this->createObjectEntity(name: 'Gemeente Demo'));
	}

	/**
	 * The link an object activity carries, given what the registry answers.
	 *
	 * @param string|null $registered What the deep link registry resolves.
	 *
	 * @return string The link set on the event.
	 */
	private function objectActivityLink(?string $registered): string {
		$deepLinks = $this->createMock(DeepLinkRegistryService::class);
		$deepLinks->method('resolveUrl')->willReturnCallback(
			static function (int $registerId, int $schemaId, array $objectData) use ($registered): ?string {
				if ($registered === null || $registerId !== 5 || $schemaId !== 12) {
					return null;
				}

				return str_replace('{uuid}', (string) $objectData['uuid'], $registered);
			}
		);
		$this->urlGenerator->method('getAbsoluteURL')->willReturnCallback(
			static fn (string $url): string => 'https://example.com' . $url
		);
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');
		$this->userSession->method('getUser')->willReturn($this->mockUser('admin'));

		$link = '';
		$event = $this->mockEvent();
		$event->method('setLink')->willReturnCallback(
			static function (string $url) use (&$link, $event): IEvent {
				$link = $url;
				return $event;
			}
		);
		$this->activityManager->method('generateEvent')->willReturn($event);

		$service = new ActivityService($this->activityManager, $this->userSession, new \OCA\OpenRegister\Notifications\Service\ActivityEntries(new \OCA\OpenRegister\Notifications\Service\ObjectDeepLinks($this->urlGenerator, $deepLinks), $this->logger), $this->logger);
		$service->publishObjectUpdated($this->createObjectEntity());

		return $link;
	}

	/**
	 * 🔴 An object an app owns links to that app's detail page.
	 *
	 * Live audit E1: a pipelinq client update in the activity stream linked to
	 * /apps/openregister/#/registers/…/objects/…, the register browser.
	 *
	 * @spec openspec/specs/activity-provider/spec.md
	 */
	public function testAnOwnedObjectLinksToItsAppsDetailPage(): void {
		self::assertSame(
			'https://example.com/apps/pipelinq/clients/abc-123',
			$this->objectActivityLink(registered: '/apps/pipelinq/clients/{uuid}')
		);
	}

	/**
	 * An object no app claims keeps the OpenRegister link.
	 *
	 * @spec openspec/specs/activity-provider/spec.md
	 */
	public function testAnUnclaimedObjectKeepsTheRegisterLink(): void {
		self::assertSame(
			'https://example.com/apps/openregister/#/registers/5/schemas/12/objects/abc-123',
			$this->objectActivityLink(registered: null)
		);
	}

	/**
	 * Publish through a recording event and return what was set on it, per setter.
	 *
	 * @param callable $publish Calls the service.
	 * @param string   $actor   The acting user.
	 *
	 * @return array<string, list<array<int, mixed>>> Setter name => the argument lists it got, in order.
	 */
	private function recordedActivity(callable $publish, string $actor='admin'): array {
		$this->userSession->method('getUser')->willReturn($this->mockUser($actor));
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$calls = [];
		$event = $this->createMock(IEvent::class);
		foreach (['setApp', 'setType', 'setAuthor', 'setTimestamp', 'setSubject', 'setObject', 'setAffectedUser', 'setLink'] as $setter) {
			$event->method($setter)->willReturnCallback(
				static function (mixed ...$args) use (&$calls, $setter, $event): IEvent {
					$calls[$setter][] = $args;
					return $event;
				}
			);
		}

		$this->activityManager->method('generateEvent')->willReturn($event);
		$this->activityManager->expects($this->once())->method('publish')->with($event);

		$publish($this->service);

		return $calls;
	}

	/**
	 * A register's creation is published as a register activity naming it and linking to it.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-openregister-must-publish-activity-events-for-register-crud-operations
	 */
	public function testARegisterCreationIsPublishedWithItsTitleObjectAndLink(): void {
		$register = $this->createRegister(title: 'Gemeente Tilburg');
		$register->setId(7);

		$calls = $this->recordedActivity(static fn (ActivityService $service) => $service->publishRegisterCreated($register));

		self::assertSame([['openregister']], $calls['setApp']);
		self::assertSame([['openregister_registers']], $calls['setType']);
		self::assertSame([['register_created', ['title' => 'Gemeente Tilburg']]], $calls['setSubject']);
		self::assertSame([['register', 7, 'Gemeente Tilburg']], $calls['setObject']);
		self::assertSame([['https://example.com/apps/openregister/#/registers/7']], $calls['setLink']);
		self::assertSame([['admin']], $calls['setAuthor']);
	}

	/**
	 * A register's update is published as register_updated.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-openregister-must-publish-activity-events-for-register-crud-operations
	 */
	public function testARegisterUpdateIsPublishedAsRegisterUpdated(): void {
		$register = $this->createRegister(title: 'Gemeente Tilburg');
		$register->setId(7);

		$calls = $this->recordedActivity(static fn (ActivityService $service) => $service->publishRegisterUpdated($register));

		self::assertSame([['openregister_registers']], $calls['setType']);
		self::assertSame([['register_updated', ['title' => 'Gemeente Tilburg']]], $calls['setSubject']);
	}

	/**
	 * A register's deletion is published as register_deleted, without a link to the gone register.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-openregister-must-publish-activity-events-for-register-crud-operations
	 */
	public function testARegisterDeletionIsPublishedWithoutALink(): void {
		$register = $this->createRegister(title: 'Gemeente Tilburg');
		$register->setId(7);

		$calls = $this->recordedActivity(static fn (ActivityService $service) => $service->publishRegisterDeleted($register));

		self::assertSame([['register_deleted', ['title' => 'Gemeente Tilburg']]], $calls['setSubject']);
		self::assertArrayNotHasKey('setLink', $calls);
	}

	/**
	 * A schema's creation is published as a schema activity naming it.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-openregister-must-publish-activity-events-for-schema-crud-operations
	 */
	public function testASchemaCreationIsPublishedWithItsTitleAndObject(): void {
		$schema = $this->createSchema(title: 'Producten');
		$schema->setId(12);

		$calls = $this->recordedActivity(static fn (ActivityService $service) => $service->publishSchemaCreated($schema));

		self::assertSame([['openregister_schemas']], $calls['setType']);
		self::assertSame([['schema_created', ['title' => 'Producten']]], $calls['setSubject']);
		self::assertSame([['schema', 12, 'Producten']], $calls['setObject']);
	}

	/**
	 * A schema's update is published as schema_updated.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-openregister-must-publish-activity-events-for-schema-crud-operations
	 */
	public function testASchemaUpdateIsPublishedAsSchemaUpdated(): void {
		$schema = $this->createSchema(title: 'Producten');
		$schema->setId(12);

		$calls = $this->recordedActivity(static fn (ActivityService $service) => $service->publishSchemaUpdated($schema));

		self::assertSame([['openregister_schemas']], $calls['setType']);
		self::assertSame([['schema_updated', ['title' => 'Producten']]], $calls['setSubject']);
	}

	/**
	 * An object's deletion is published as object_deleted, without a link to the gone object.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-openregister-must-publish-activity-events-for-object-crud-operations
	 */
	public function testAnObjectDeletionIsPublishedWithoutALink(): void {
		$calls = $this->recordedActivity(
			fn (ActivityService $service) => $service->publishObjectDeleted($this->createObjectEntity(name: 'Omgevingsvergunning'))
		);

		self::assertSame([['openregister_objects']], $calls['setType']);
		self::assertSame([['object_deleted', ['title' => 'Omgevingsvergunning']]], $calls['setSubject']);
		self::assertArrayNotHasKey('setLink', $calls);
	}
}
