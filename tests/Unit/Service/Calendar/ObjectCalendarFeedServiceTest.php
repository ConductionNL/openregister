<?php

/**
 * Unit tests for ObjectCalendarFeedService.
 *
 * THE LEAST-PRIVILEGED PROBE LIVES HERE. A feed is a durable, session-less
 * read surface, so the test that matters most is not "does it render" but
 * "whose eyes does it render through". Two assertions carry that: the render
 * runs inside runAs() for the principal the token names, and the object query
 * it issues carries RBAC and multi-tenancy on. A feed that quietly dropped
 * either would look, from every other test, exactly like one that works.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calendar;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use DateTimeZone;
use OCA\OpenRegister\Db\CalendarFeedToken;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Kernel\Contracts\Search\SavedView;
use OCA\OpenRegister\Kernel\Contracts\Search\SavedViewsInterface;
use OCA\OpenRegister\Service\Calendar\IcalendarWriter;
use OCA\OpenRegister\Service\Calendar\ObjectCalendarFeedService;
use OCA\OpenRegister\Service\Calendar\ObjectCalendarFeedRendering;
use OCA\OpenRegister\Service\Calendar\ObjectCalendarFeedSources;
use OCA\OpenRegister\Service\Calendar\ObjectDateEventBuilder;
use OCA\OpenRegister\Service\Calendar\ObjectDateOccurrence;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IDateTimeZone;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class ObjectCalendarFeedServiceTest extends TestCase {

	private ObjectService&MockObject $objects;
	private SchemaMapper&MockObject $schemas;
	private SavedViewsInterface&MockObject $views;
	private IUserManager&MockObject $userManager;
	private IDateTimeZone&MockObject $dateTimeZone;
	private ObjectDateEventBuilder&MockObject $eventBuilder;
	private ObjectCalendarFeedService $service;

	/**
	 * The arguments the last searchObjectsPaginated() call carried.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $searchCall = null;

	/**
	 * The user runAs() was handed, if any.
	 *
	 * @var IUser|null
	 */
	private ?IUser $ranAs = null;

	/**
	 * What the mocked search answers with.
	 *
	 * @var array<int, ObjectEntity>
	 */
	private array $objectsToReturn = [];

	protected function setUp(): void {
		parent::setUp();

		$this->objects = $this->createMock(ObjectService::class);
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->views = $this->createMock(SavedViewsInterface::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->dateTimeZone = $this->createMock(IDateTimeZone::class);
		$this->eventBuilder = $this->createMock(ObjectDateEventBuilder::class);

		$this->dateTimeZone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Amsterdam'));

		$this->objects->method('runAs')->willReturnCallback(
			function (IUser $user, callable $operation) {
				$this->ranAs = $user;
				return $operation();
			}
		);

		$this->objects->method('searchObjectsPaginated')->willReturnCallback(
			function (
				array $query = [],
				bool $_rbac = true,
				bool $_multitenancy = true,
				SearchOptions $options = new SearchOptions(),
			): array {
				$this->searchCall = [
					'query' => $query,
					'_rbac' => $_rbac,
					'_multitenancy' => $_multitenancy,
					'views' => $options->views,
				];

				return ['results' => $this->objectsToReturn];
			}
		);

		$this->service = new ObjectCalendarFeedService(
			new ObjectCalendarFeedSources(
				$this->objectsIn($this->objects),
				$this->schemas,
				$this->views,
				$this->userManager
			),
			new ObjectCalendarFeedRendering(
				$this->dateTimeZone,
				$this->builderIn($this->eventBuilder),
				new IcalendarWriter()
			),
			$this->createMock(LoggerInterface::class)
		);
	}

	private function token(string $scopeType = CalendarFeedToken::SCOPE_SCHEMA, string $scopeId = '9'): CalendarFeedToken {
		$token = new CalendarFeedToken();
		$token->setToken('feed-token');
		$token->setUserId('caseworker');
		$token->setScopeType($scopeType);
		$token->setScopeId($scopeId);

		return $token;
	}

	private function calendarSchema(array $dates): Schema {
		$schema = new Schema();
		$schema->setId(9);
		$schema->setTitle('Bezwaren');
		$schema->setConfiguration(
			[
				'calendarProvider' => [
					'enabled' => true,
					'dtstart' => 'beslistermijn',
					'titleTemplate' => '{{title}}',
					'dates' => $dates,
				],
			]
		);

		return $schema;
	}

	private function anObject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('object-uuid');
		$object->setRegister('7');
		$object->setSchema('9');
		$object->setObject(['title' => 'Bezwaar', 'beslistermijn' => '2026-10-20']);

		return $object;
	}

	private function aUser(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}

	public function testTheFeedIsRenderedAsThePrincipalTheTokenNames(): void {
		$user = $this->aUser('caseworker');
		$this->userManager->method('get')->with('caseworker')->willReturn($user);
		$this->schemas->method('find')->willReturn($this->calendarSchema(['beslistermijn' => ['kind' => 'deadline']]));
		$this->objectsToReturn = [$this->anObject()];
		$this->eventBuilder->method('build')->willReturn(
			['lines' => ['BEGIN:VEVENT', 'UID:one', 'END:VEVENT'], 'years' => [2026, 2026]]
		);

		$body = $this->service->render(token: $this->token());

		$this->assertNotNull($body);
		$this->assertSame($user, $this->ranAs, 'The feed must render inside runAs() for the token holder.');
	}

	public function testTheObjectQueryCarriesRbacAndMultiTenancy(): void {
		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->schemas->method('find')->willReturn($this->calendarSchema(['beslistermijn' => ['kind' => 'deadline']]));
		$this->objectsToReturn = [];

		$this->service->render(token: $this->token());

		$this->assertNotNull($this->searchCall, 'The feed must go through the object search path.');
		$this->assertTrue($this->searchCall['_rbac'], 'A feed that drops RBAC lists objects its holder may not read.');
		$this->assertTrue($this->searchCall['_multitenancy']);
		$this->assertSame(['schema' => ['9']], $this->searchCall['query']['@self']);
	}

	public function testAFeedOverASavedViewCarriesTheViewsFilters(): void {
		$view = new SavedView(id: 0, uuid: 'view-uuid', name: 'Mijn openstaande zaken', presentation: null);

		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->views->method('find')->with('view-uuid')->willReturn($view);
		$this->objectsToReturn = [];

		$body = $this->service->render(
			token: $this->token(scopeType: CalendarFeedToken::SCOPE_VIEW, scopeId: 'view-uuid')
		);

		$this->assertNotNull($body);
		$this->assertSame(['view-uuid'], $this->searchCall['views']);
		$this->assertArrayNotHasKey('@self', $this->searchCall['query']);
		$this->assertStringContainsString('X-WR-CALNAME:Mijn openstaande zaken', $body);
	}

	public function testAnUnresolvablePrincipalAnswersNothingRatherThanTheRegister(): void {
		$this->userManager->method('get')->willReturn(null);

		$this->assertNull($this->service->render(token: $this->token()));
		$this->assertNull($this->searchCall, 'No object query may run for a principal that does not resolve.');
	}

	public function testASchemaThatDeclaresNoDateKindsPublishesAnEmptyCalendar(): void {
		$schema = new Schema();
		$schema->setId(9);
		$schema->setTitle('Bezwaren');
		$schema->setConfiguration([]);

		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->schemas->method('find')->willReturn($schema);
		$this->objectsToReturn = [$this->anObject()];
		$this->eventBuilder->expects($this->never())->method('build');

		$body = $this->service->render(token: $this->token());

		$this->assertNotNull($body);
		$this->assertStringNotContainsString('BEGIN:VEVENT', $body);
		$this->assertStringContainsString('BEGIN:VCALENDAR', $body);
	}

	public function testAnArchivedObjectLeavesTheFeed(): void {
		$object = $this->anObject();
		$object->setDeleted(['deleted' => '2026-09-14T10:00:00+02:00', 'deletedBy' => 'admin']);

		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->schemas->method('find')->willReturn($this->calendarSchema(['beslistermijn' => ['kind' => 'deadline']]));
		$this->objectsToReturn = [$object];
		$this->eventBuilder->expects($this->never())->method('build');

		$body = $this->service->render(token: $this->token());

		$this->assertNotNull($body);
		$this->assertStringNotContainsString('BEGIN:VEVENT', $body);
	}

	public function testAFeedWhoseRenderFailsAnswersNothing(): void {
		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->schemas->method('find')->willReturn($this->calendarSchema(['beslistermijn' => ['kind' => 'deadline']]));
		$this->objectsToReturn = [$this->anObject()];
		$this->eventBuilder->method('build')->willThrowException(new \RuntimeException('template broken'));

		$this->assertNull($this->service->render(token: $this->token()), 'a failed render answers nothing, never half a calendar');
	}

	public function testASchemaWithoutATitleIsNamedOpenRegister(): void {
		$schema = $this->calendarSchema(['beslistermijn' => ['kind' => 'deadline']]);
		$schema->setTitle('   ');

		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->schemas->method('find')->willReturn($schema);
		$this->objectsToReturn = [];

		$body = $this->service->render(token: $this->token());

		$this->assertStringContainsString('X-WR-CALNAME:OpenRegister', (string)$body);
	}

	/**
	 * A tenant time zone that cannot be read (a broken user or system setting) does not break the feed: its events
	 * are published in UTC.
	 *
	 * @return void
	 */
	public function testAnUnreadableTenantTimeZoneFallsBackToUtc(): void {
		$dateTimeZone = $this->createMock(IDateTimeZone::class);
		$dateTimeZone->method('getTimeZone')->willThrowException(new \RuntimeException('no such zone'));
		$zones = [];
		$builder = $this->createMock(ObjectDateEventBuilder::class);
		$builder->method('build')->willReturnCallback(
			static function (ObjectDateOccurrence $occurrence) use (&$zones): array {
				$zones[] = $occurrence->timeZone->getName();
				return ['lines' => ['BEGIN:VEVENT', 'UID:one', 'END:VEVENT'], 'years' => [2026, 2026]];
			}
		);
		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->schemas->method('find')->willReturn($this->calendarSchema(['beslistermijn' => ['kind' => 'deadline']]));
		$this->objectsToReturn = [$this->anObject()];

		$body = $this->serviceWith(objects: $this->objects, dateTimeZone: $dateTimeZone, builder: $builder)->render(token: $this->token());

		$this->assertNotNull($body);
		$this->assertStringContainsString('UID:one', $body);
		$this->assertSame(['UTC'], $zones);
	}

	/**
	 * A search page without a result list (an older or failing search path) publishes an empty calendar rather than
	 * failing the feed.
	 *
	 * @return void
	 */
	public function testASearchPageWithoutAResultListPublishesAnEmptyCalendar(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$objects->method('searchObjectsPaginated')->willReturn(['results' => 'not a list', 'total' => 1]);
		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->schemas->method('find')->willReturn($this->calendarSchema(['beslistermijn' => ['kind' => 'deadline']]));
		$this->eventBuilder->expects($this->never())->method('build');

		$service = $this->serviceWith(objects: $objects, dateTimeZone: $this->dateTimeZone, builder: $this->eventBuilder);
		$body = $service->render(token: $this->token());

		$this->assertNotNull($body);
		$this->assertStringContainsString('BEGIN:VCALENDAR', $body);
		$this->assertStringNotContainsString('BEGIN:VEVENT', $body);
	}

	/**
	 * The service over other collaborators, with this test's schemas, views and users.
	 *
	 * @param ObjectOperationsInterface $objects      The object service.
	 * @param IDateTimeZone             $dateTimeZone The tenant zone.
	 * @param ObjectDateEventBuilder    $builder      The event builder.
	 *
	 * @return ObjectCalendarFeedService The service.
	 */
	private function serviceWith(
		ObjectOperationsInterface $objects,
		IDateTimeZone $dateTimeZone,
		ObjectDateEventBuilder $builder
	): ObjectCalendarFeedService {
		return new ObjectCalendarFeedService(
			new ObjectCalendarFeedSources($this->objectsIn($objects), $this->schemas, $this->views, $this->userManager),
			new ObjectCalendarFeedRendering($dateTimeZone, $this->builderIn($builder), new IcalendarWriter()),
			$this->createMock(LoggerInterface::class)
		);
	}//end serviceWith()

	public function testAViewObjectWhoseSchemaCannotBeReadAddsNoEvents(): void {
		$view = new SavedView(id: 0, uuid: 'view-uuid', name: 'Mijn zaken', presentation: null);

		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->views->method('find')->willReturn($view);
		$this->schemas->method('find')->willThrowException(new \RuntimeException('schema 9 gone'));
		$this->objectsToReturn = [$this->anObject()];
		$this->eventBuilder->expects($this->never())->method('build');

		$body = $this->service->render(token: $this->token(scopeType: CalendarFeedToken::SCOPE_VIEW, scopeId: 'view-uuid'));

		$this->assertNotNull($body, 'the view still answers, its other objects would still show');
		$this->assertStringNotContainsString('BEGIN:VEVENT', $body);
		$this->assertStringContainsString('X-WR-CALNAME:Mijn zaken', $body);
	}

	public function testAScopeThatNoLongerExistsAnswersNothing(): void {
		$this->userManager->method('get')->willReturn($this->aUser('caseworker'));
		$this->schemas->method('find')->willThrowException(new \RuntimeException('gone'));

		$this->assertNull($this->service->render(token: $this->token()));
	}
	/**
	 * A container that answers the object service, as the DI container does on first use.
	 *
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return ContainerInterface The container.
	 */
	private function objectsIn(ObjectOperationsInterface $objects): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);
		return $container;
	}//end objectsIn()
	/**
	 * A container that answers the event builder, as the DI container does on first use.
	 *
	 * @param ObjectDateEventBuilder $builder The event builder.
	 *
	 * @return ContainerInterface The container.
	 */
	private function builderIn(ObjectDateEventBuilder $builder): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectDateEventBuilder::class)->willReturn($builder);
		return $container;
	}//end builderIn()
}
