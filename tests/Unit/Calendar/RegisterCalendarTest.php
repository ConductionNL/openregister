<?php

/**
 * Unit tests for RegisterCalendar
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\CalendarDefinition;
use OCA\OpenRegister\Calendar\CalendarEventTransformer;
use OCA\OpenRegister\Calendar\RegisterCalendar;
use OCA\OpenRegister\Calendar\RegisterCalendarSources;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCP\Constants;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class RegisterCalendarTest extends TestCase {
	private RegisterCalendar $calendar;
	private Schema $schema;
	private MagicMapper $magicMapper;
	private RegisterMapper $registerMapper;
	private CalendarEventTransformer $transformer;
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->schema = new Schema();
		$this->schema->setId(42);
		$this->schema->setTitle('Test Schema');

		$this->magicMapper = $this->createMock(MagicMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->transformer = $this->createMock(CalendarEventTransformer::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'displayName' => 'Test Calendar',
			'color' => '#FF0000',
		];

		$this->calendar = new RegisterCalendar(
			new CalendarDefinition($this->schema, $config),
			'principals/users/admin',
			$this->sources()
		);
	}

	public function testGetKeyReturnsSchemaBasedKey(): void {
		$this->assertSame('openregister-schema-42', $this->calendar->getKey());
	}

	public function testGetUriReturnsSchemaBasedUri(): void {
		$this->assertSame('openregister-schema-42', $this->calendar->getUri());
	}

	public function testGetDisplayNameReturnsConfiguredName(): void {
		$this->assertSame('Test Calendar', $this->calendar->getDisplayName());
	}

	public function testGetDisplayNameFallsBackToSchemaTitle(): void {
		$calendar = new RegisterCalendar(
			new CalendarDefinition($this->schema, ['enabled' => true, 'dtstart' => 'd', 'titleTemplate' => '{t}']),
			'principals/users/admin',
			$this->sources()
		);

		$this->assertSame('Test Schema', $calendar->getDisplayName());
	}

	public function testGetDisplayColorReturnsConfiguredColor(): void {
		$this->assertSame('#FF0000', $this->calendar->getDisplayColor());
	}

	public function testGetDisplayColorDefaultsWhenNotConfigured(): void {
		$calendar = new RegisterCalendar(
			new CalendarDefinition($this->schema, ['enabled' => true, 'dtstart' => 'd', 'titleTemplate' => '{t}']),
			'principals/users/admin',
			$this->sources()
		);

		$this->assertSame('#0082C9', $calendar->getDisplayColor());
	}

	public function testGetPermissionsReturnsReadOnly(): void {
		$this->assertSame(Constants::PERMISSION_READ, $this->calendar->getPermissions());
	}

	public function testIsDeletedReturnsFalse(): void {
		$this->assertFalse($this->calendar->isDeleted());
	}

	public function testSearchReturnsEmptyForInvalidPrincipal(): void {
		$calendar = new RegisterCalendar(
			new CalendarDefinition($this->schema, ['enabled' => true, 'dtstart' => 'd', 'titleTemplate' => '{t}']),
			'principals/groups/everyone',
			$this->sources()
		);

		$result = $calendar->search('', [], ['types' => []]);
		$this->assertSame([], $result);
	}

	public function testSearchReturnsTransformedEvents(): void {
		$register = new Register();
		$register->setId(1);
		$register->setSchemas([42]);

		$this->registerMapper->method('findAll')->willReturn([$register]);

		$object = new ObjectEntity();
		$this->magicMapper->method('findAllInRegisterSchemaTable')
			->willReturn([$object]);

		$eventArray = [
			'id' => 'openregister-42-test-uuid',
			'type' => 'VEVENT',
			'calendar-key' => 'openregister-schema-42',
			'calendar-uri' => 'openregister-schema-42',
			'objects' => [
				['SUMMARY' => ['Test Event', []]],
			],
		];

		$this->transformer->method('transform')->willReturn($eventArray);

		$result = $this->calendar->search('', [], ['types' => []]);

		$this->assertCount(1, $result);
		$this->assertSame('openregister-42-test-uuid', $result[0]['id']);
	}

	public function testTheCalDavWrapperReadsTheCalendarOnceForTheListingAndItsLookups(): void {
		$register = new Register();
		$register->setId(1);
		$register->setSchemas([42]);
		$this->registerMapper->method('findAll')->willReturn([$register]);
		$this->magicMapper->expects($this->once())->method('findAllInRegisterSchemaTable')->willReturn([new ObjectEntity()]);
		$this->transformer->method('transform')->willReturn(
			[
				'id' => 'openregister-42-u-1',
				'type' => 'VEVENT',
				'objects' => [['UID' => ['openregister-42-u-1', []], 'DTSTART' => ['20261020', ['VALUE' => 'DATE']], 'SUMMARY' => ['Termijn', []]]],
			]
		);

		$this->assertCount(1, $this->calendar->search(''));
		$this->assertCount(1, $this->calendar->search('openregister-42-u-1.ics', ['X-FILENAME']));
		$this->assertCount(1, $this->calendar->search('openregister-42-u-1', ['UID']));
	}

	public function testSearchSkipsNullTransformResults(): void {
		$register = new Register();
		$register->setSchemas([42]);
		$this->registerMapper->method('findAll')->willReturn([$register]);

		$object = new ObjectEntity();
		$this->magicMapper->method('findAllInRegisterSchemaTable')
			->willReturn([$object]);

		// Transformer returns null for objects with no date.
		$this->transformer->method('transform')->willReturn(null);

		$result = $this->calendar->search('', [], ['types' => []]);

		$this->assertCount(0, $result);
	}

	public function testSearchFiltersEventsByPattern(): void {
		$register = new Register();
		$register->setSchemas([42]);
		$this->registerMapper->method('findAll')->willReturn([$register]);

		$object1 = new ObjectEntity();
		$object2 = new ObjectEntity();

		$this->magicMapper->method('findAllInRegisterSchemaTable')
			->willReturn([$object1, $object2]);

		$this->transformer->method('transform')
			->willReturnOnConsecutiveCalls(
				[
					'id' => 'e1', 'type' => 'VEVENT',
					'calendar-key' => 'k', 'calendar-uri' => 'k',
					'objects' => [['SUMMARY' => ['Matching Event', []]]],
				],
				[
					'id' => 'e2', 'type' => 'VEVENT',
					'calendar-key' => 'k', 'calendar-uri' => 'k',
					'objects' => [['SUMMARY' => ['Other Thing', []]]],
				]
			);

		$result = $this->calendar->search('Matching');

		$this->assertCount(1, $result);
		$this->assertSame('e1', $result[0]['id']);
	}

	public function testSearchReturnsEmptyWhenNoRegistersContainSchema(): void {
		$register = new Register();
		$register->setSchemas([99]);  // Different schema ID
		$this->registerMapper->method('findAll')->willReturn([$register]);

		$result = $this->calendar->search('', [], ['types' => []]);

		$this->assertSame([], $result);
	}

	/**
	 * Nextcloud's CalDAV wrapper asks with no arguments, or by UID or file name,
	 * and gets VEVENT components; empty properties are left out.
	 *
	 * @return void
	 */
	public function testTheCaldavWrapperGetsComponentsFilteredByUidOrFileName(): void {
		$register = new Register();
		$register->setSchemas([42]);
		$this->registerMapper->method('findAll')->willReturn([$register]);
		$this->magicMapper->method('findAllInRegisterSchemaTable')->willReturn([new ObjectEntity(), new ObjectEntity()]);

		$event = static fn (string $uid): array => [
			'id' => $uid, 'type' => 'VEVENT', 'calendar-key' => 'k', 'calendar-uri' => 'k',
			'objects' => [['UID' => [$uid, []], 'SUMMARY' => ['Zitting ' . $uid, []], 'DESCRIPTION' => [], 'LOCATION' => 'not a pair']],
		];
		$this->transformer->method('transform')->willReturnOnConsecutiveCalls(
			$event('u-1'), $event('u-2'), $event('u-1'), $event('u-2'), $event('u-1'), $event('u-2')
		);

		$all = $this->calendar->search();
		$this->assertCount(2, $all);
		$this->assertInstanceOf(\Sabre\VObject\Component\VEvent::class, $all[0]);
		$this->assertSame('u-1', (string)$all[0]->UID);
		$this->assertSame('Zitting u-1', (string)$all[0]->SUMMARY);
		$this->assertNull($all[0]->DESCRIPTION);
		$this->assertNull($all[0]->LOCATION);

		$byUid = $this->calendar->search('u-2', ['UID']);
		$this->assertCount(1, $byUid);
		$this->assertSame('u-2', (string)$byUid[0]->UID);

		$byFileName = $this->calendar->search('u-1.ics', ['X-FILENAME']);
		$this->assertCount(1, $byFileName);
		$this->assertSame('u-1', (string)$byFileName[0]->UID);
	}

	public function testARegisterListingTheSchemaIdAsTextIsSearched(): void {
		$register = new Register();
		$register->setSchemas(['42']);
		$this->registerMapper->method('findAll')->willReturn([$register]);
		$this->magicMapper->expects($this->once())->method('findAllInRegisterSchemaTable')->willReturn([new ObjectEntity()]);
		$this->transformer->method('transform')->willReturn(['id' => 'e1', 'objects' => [['SUMMARY' => ['Zitting', []]]]]);

		$this->assertCount(1, $this->calendar->search('', [], ['types' => []]));
	}

	public function testAFailingRegisterLookupIsLoggedAndAnsweredEmpty(): void {
		$this->registerMapper->method('findAll')->willThrowException(new \RuntimeException('db gone'));
		$this->magicMapper->expects($this->never())->method('findAllInRegisterSchemaTable');
		$this->logger->expects($this->once())->method('warning')->with(
			'[RegisterCalendar] Failed to find registers for schema 42: db gone',
			$this->callback(static fn (array $context): bool => ($context['exception'] ?? null) instanceof \RuntimeException)
		);

		$this->assertSame([], $this->calendar->search('', [], ['types' => []]));
	}

	public function testAFailingRegisterIsLoggedAndTheOthersStillAnswer(): void {
		$broken = new Register();
		$broken->setId(5);
		$broken->setSchemas([42]);
		$working = new Register();
		$working->setId(6);
		$working->setSchemas([42]);
		$this->registerMapper->method('findAll')->willReturn([$broken, $working]);
		$this->magicMapper->method('findAllInRegisterSchemaTable')->willReturnOnConsecutiveCalls(
			$this->throwException(new \RuntimeException('table missing')),
			[new ObjectEntity()]
		);
		$this->transformer->method('transform')->willReturn(['id' => 'e1', 'objects' => [['SUMMARY' => ['Zitting', []]]]]);
		$this->logger->expects($this->once())->method('warning')->with(
			'[RegisterCalendar] Failed to query register 5: table missing',
			$this->callback(static fn (array $context): bool => ($context['exception'] ?? null) instanceof \RuntimeException)
		);

		$this->assertCount(1, $this->calendar->search('', [], ['types' => []]));
	}

	private function sources(): RegisterCalendarSources {
		return new RegisterCalendarSources(
			new SchemaCatalog($this->registerMapper, $this->createMock(SchemaMapper::class), $this->magicMapper),
			$this->transformer,
			$this->logger
		);
	}
}
