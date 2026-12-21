<?php

/**
 * Unit tests for CalendarEventTransformer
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;

class CalendarEventTransformerTest extends TestCase {
	private CalendarEventTransformer $transformer;
	private Schema $schema;

	protected function setUp(): void {
		$this->transformer = new CalendarEventTransformer();

		$this->schema = new Schema();
		$this->schema->setId(12);
		$this->schema->setTitle('Zaken');
		$this->schema->setProperties([
			'startdatum' => ['type' => 'string', 'format' => 'date'],
			'einddatum' => ['type' => 'string', 'format' => 'date'],
			'naam' => ['type' => 'string'],
			'locatie' => ['type' => 'string'],
		]);
	}

	private function createObjectEntity(array $data, string $uuid = 'abc-123', int $register = 5): ObjectEntity {
		$object = new ObjectEntity();
		$object->setObject($data);
		$object->setUuid($uuid);
		$object->setRegister($register);
		return $object;
	}

	public function testAllDayEventTransformation(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test Zaak',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => true,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertNotNull($result);
		$this->assertSame('DATE', $result['objects'][0]['DTSTART'][1]['VALUE']);
		$this->assertSame('20260325', $result['objects'][0]['DTSTART'][0]);
	}

	public function testDateTimeEventTransformation(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25T14:00:00',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('DATE-TIME', $result['objects'][0]['DTSTART'][1]['VALUE']);
		$this->assertSame('20260325T140000Z', $result['objects'][0]['DTSTART'][0]);
	}

	public function testTitleTemplateInterpolation(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Vergunning',
			'locatie' => 'Tilburg',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{{naam}} - {{locatie}}',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('Vergunning - Tilburg', $result['objects'][0]['SUMMARY'][0]);
	}

	public function testTitleTemplateWithMissingFields(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{{naam}} - {{missing}}',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame(' - ', $result['objects'][0]['SUMMARY'][0]);
	}

	public function testDescriptionTemplateInterpolation(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
			'locatie' => 'Amsterdam',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{{naam}}',
			'descriptionTemplate' => 'Locatie: {{locatie}}',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('Locatie: Amsterdam', $result['objects'][0]['DESCRIPTION'][0]);
	}

	public function testLocationFieldMapping(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
			'locatie' => 'Kerkstraat 42',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'locationField' => 'locatie',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('Kerkstraat 42', $result['objects'][0]['LOCATION'][0]);
	}

	public function testAnEmptyLocationValueAddsNoLocation(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
			'locatie' => '',
		]);
		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'locationField' => 'locatie',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertArrayNotHasKey('LOCATION', $result['objects'][0]);
	}

	public function testStatusMappingWithConfiguredMapping(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
			'status' => 'afgerond',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'statusField' => 'status',
			'statusMapping' => [
				'open' => 'CONFIRMED',
				'afgerond' => 'CANCELLED',
			],
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('CANCELLED', $result['objects'][0]['STATUS'][0]);
	}

	public function testDefaultStatusWhenNoMappingConfigured(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('CONFIRMED', $result['objects'][0]['STATUS'][0]);
	}

	public function testTranspIsAlwaysTransparent(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('TRANSPARENT', $result['objects'][0]['TRANSP'][0]);
	}

	public function testUrlGeneration(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
		], 'abc-123', 5);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('/apps/openregister/objects/5/12/abc-123', $result['objects'][0]['URL'][0]);
	}

	/**
	 * With the URL generator the event URL is absolute (RFC 5545 URL is a URI) and
	 * carries the instance's public address.
	 */
	public function testUrlIsAbsoluteThroughTheUrlGenerator(): void {
		$urls = $this->createMock(\OCP\IURLGenerator::class);
		$urls->expects($this->once())->method('linkToRouteAbsolute')
			->with('openregister.ui.objectDetail', ['register' => '5', 'schema' => '12', 'id' => 'abc-123'])
			->willReturn('https://raad.gemeente.nl/apps/openregister/objects/5/12/abc-123');

		$object = $this->createObjectEntity(['startdatum' => '2026-03-25', 'naam' => 'Test'], 'abc-123', 5);
		$config = ['enabled' => true, 'dtstart' => 'startdatum', 'titleTemplate' => '{naam}'];

		$result = (new CalendarEventTransformer($urls))->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('https://raad.gemeente.nl/apps/openregister/objects/5/12/abc-123', $result['objects'][0]['URL'][0]);
	}

	public function testCategoriesIncludeOpenRegisterAndSchemaName(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$categories = $result['objects'][0]['CATEGORIES'][0];
		$this->assertSame(['OpenRegister', 'Zaken'], $categories);
	}

	public function testUidStability(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
		], 'stable-uuid-123');

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
		];

		$result1 = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));
		$result2 = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame($result1['id'], $result2['id']);
		$this->assertSame('openregister-12-stable-uuid-123', $result1['id']);
	}

	public function testAutoDetectionOfAllDayFromPropertyFormat(): void {
		// Schema has 'startdatum' with format 'date' -> should be all-day.
		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			// No explicit allDay setting.
		];

		$isAllDay = (new CalendarDefinition($this->schema, $config))->allDay();

		$this->assertTrue($isAllDay);
	}

	public function testExplicitAllDayOverride(): void {
		// Even though property format is 'date', explicit allDay=false overrides.
		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$isAllDay = (new CalendarDefinition($this->schema, $config))->allDay();

		$this->assertFalse($isAllDay);
	}

	public function testReturnsNullWhenDtstartFieldEmpty(): void {
		$object = $this->createObjectEntity([
			'naam' => 'Test',
			// No startdatum.
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertNull($result);
	}

	public function testDefaultDtendForAllDayEvent(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => true,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		// Default DTEND should be start + 1 day.
		$this->assertSame('20260326', $result['objects'][0]['DTEND'][0]);
		$this->assertSame('DATE', $result['objects'][0]['DTEND'][1]['VALUE']);
	}

	public function testConfiguredDtendField(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'einddatum' => '2026-04-10',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'dtend' => 'einddatum',
			'titleTemplate' => '{naam}',
			'allDay' => true,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('20260410', $result['objects'][0]['DTEND'][0]);
	}

	/**
	 * A configured end field the object leaves empty falls back to the default end: the next day for an all-day event.
	 *
	 * @return void
	 */
	public function testAConfiguredEndFieldTheObjectLeavesEmptyEndsTheNextDay(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25',
			'einddatum' => '',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'dtend' => 'einddatum',
			'titleTemplate' => '{naam}',
			'allDay' => true,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('20260326', $result['objects'][0]['DTEND'][0]);
		$this->assertSame('DATE', $result['objects'][0]['DTEND'][1]['VALUE']);
	}

	public function testNaiveDateTimeKeepsZSuffix(): void {
		// Backward-compatibility: a naive ISO-8601 string (no zone marker)
		// is still treated as UTC and emitted with `Z`.
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25T14:00:00',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('20260325T140000Z', $result['objects'][0]['DTSTART'][0]);
		$this->assertSame('DATE-TIME', $result['objects'][0]['DTSTART'][1]['VALUE']);
		$this->assertArrayNotHasKey('TZID', $result['objects'][0]['DTSTART'][1]);
	}

	public function testExplicitUtcSuffixEmitsZ(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25T14:00:00Z',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('20260325T140000Z', $result['objects'][0]['DTSTART'][0]);
		$this->assertArrayNotHasKey('TZID', $result['objects'][0]['DTSTART'][1]);
	}

	public function testZeroOffsetIsTreatedAsUtc(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25T14:00:00+00:00',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('20260325T140000Z', $result['objects'][0]['DTSTART'][0]);
		$this->assertArrayNotHasKey('TZID', $result['objects'][0]['DTSTART'][1]);
	}

	public function testPositiveOffsetIsConvertedToUtc(): void {
		// 14:00 in +02:00 == 12:00 UTC. The previous implementation
		// emitted `20260325T140000Z`, mis-stating the instant by two
		// hours — this is the regression the fix addresses.
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25T14:00:00+02:00',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('20260325T120000Z', $result['objects'][0]['DTSTART'][0]);
		$this->assertSame('DATE-TIME', $result['objects'][0]['DTSTART'][1]['VALUE']);
		$this->assertArrayNotHasKey('TZID', $result['objects'][0]['DTSTART'][1]);
	}

	public function testNegativeOffsetIsConvertedToUtc(): void {
		// 09:00 in -05:00 == 14:00 UTC.
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25T09:00:00-05:00',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('20260325T140000Z', $result['objects'][0]['DTSTART'][0]);
		$this->assertArrayNotHasKey('TZID', $result['objects'][0]['DTSTART'][1]);
	}

	public function testDefaultDtendPreservesNonUtcOffset(): void {
		// DTSTART carries `+02:00`; default DTEND is start + 1 hour and
		// must also be UTC-converted, not slapped with a literal `Z`.
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25T14:00:00+02:00',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		// 14:00 +02:00 + 1h == 13:00 UTC.
		$this->assertSame('20260325T130000Z', $result['objects'][0]['DTEND'][0]);
	}

	public function testConfiguredDtendFieldHonoursOffset(): void {
		$object = $this->createObjectEntity([
			'startdatum' => '2026-03-25T14:00:00+02:00',
			'einddatum' => '2026-03-25T16:30:00+02:00',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'dtend' => 'einddatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		$this->assertSame('20260325T120000Z', $result['objects'][0]['DTSTART'][0]);
		$this->assertSame('20260325T143000Z', $result['objects'][0]['DTEND'][0]);
	}

	public function testMalformedDatetimeFallsBackSafely(): void {
		$object = $this->createObjectEntity([
			'startdatum' => 'not-a-date',
			'naam' => 'Test',
		]);

		$config = [
			'enabled' => true,
			'dtstart' => 'startdatum',
			'titleTemplate' => '{naam}',
			'allDay' => false,
		];

		$result = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config));

		// Falls back to the epoch as a UTC instant rather than throwing.
		$this->assertNotNull($result);
		$this->assertSame('19700101T000000Z', $result['objects'][0]['DTSTART'][0]);
	}

	/**
	 * A date-only field on an all-day schema is a DATE event from that day to
	 * the next, with no time in either value.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#scenario-all-day-events-from-date-only-fields
	 *
	 * @return void
	 */
	public function testADateOnlyFieldGivesAnAllDayEventEndingTheNextDay(): void {
		$object = $this->createObjectEntity(['publicatiedatum' => '2026-03-25', 'naam' => 'Besluit']);
		$config = ['enabled' => true, 'dtstart' => 'publicatiedatum', 'titleTemplate' => '{naam}', 'allDay' => true];

		$vevent = $this->transformer->transform($object, new CalendarDefinition($this->schema, $config))['objects'][0];

		$this->assertSame(['20260325', ['VALUE' => 'DATE']], $vevent['DTSTART']);
		$this->assertSame(['20260326', ['VALUE' => 'DATE']], $vevent['DTEND']);
	}//end testADateOnlyFieldGivesAnAllDayEventEndingTheNextDay()

	/**
	 * Without a dtend field the event still has an end: the start plus one day
	 * for an all-day deadline, plus one hour for a timed one.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#scenario-events-without-dtend-configured-use-dtstart-as-single-point
	 *
	 * @return void
	 */
	public function testWithoutADtendTheEventEndsADayOrAnHourAfterItsStart(): void {
		$allDay = $this->transformer->transform(
			$this->createObjectEntity(['deadline' => '2026-04-01', 'naam' => 'Termijn']),
			new CalendarDefinition($this->schema, ['enabled' => true, 'dtstart' => 'deadline', 'titleTemplate' => '{naam}', 'allDay' => true])
		)['objects'][0];
		$timed  = $this->transformer->transform(
			$this->createObjectEntity(['deadline' => '2026-04-01T09:30:00Z', 'naam' => 'Termijn']),
			new CalendarDefinition($this->schema, ['enabled' => true, 'dtstart' => 'deadline', 'titleTemplate' => '{naam}', 'allDay' => false])
		)['objects'][0];

		$this->assertSame(
			[['20260401', ['VALUE' => 'DATE']], ['20260402', ['VALUE' => 'DATE']]],
			[$allDay['DTSTART'], $allDay['DTEND']]
		);
		$this->assertSame(
			[['20260401T093000Z', ['VALUE' => 'DATE-TIME']], ['20260401T103000Z', ['VALUE' => 'DATE-TIME']]],
			[$timed['DTSTART'], $timed['DTEND']]
		);
	}//end testWithoutADtendTheEventEndsADayOrAnHourAfterItsStart()
}
