<?php

/**
 * Date values that carry a named time zone, bracketed or as DateTime reads it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\CalendarDefinition;
use OCA\OpenRegister\Calendar\CalendarEventTransformer;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A named zone keeps its wall-clock and TZID; an abbreviation is a fixed offset; UTC stays `Z`.
 *
 * Before: the bracketed form failed to parse and became the 1970 placeholder, and
 * `... Europe/Amsterdam` was written as the same wall-clock in UTC, an hour off.
 */
class CalendarEventTransformerNamedZoneTest extends TestCase {
	private CalendarEventTransformer $transformer;

	protected function setUp(): void {
		$this->transformer = new CalendarEventTransformer();
	}

	/**
	 * @return array<string, array{string, array}>
	 */
	public static function values(): array {
		$amsterdam = ['VALUE' => 'DATE-TIME', 'TZID' => 'Europe/Amsterdam'];
		$utc = ['VALUE' => 'DATE-TIME'];
		return [
			'bracketed zone' => ['2026-03-01T10:00:00[Europe/Amsterdam]', ['20260301T100000', $amsterdam]],
			'bracketed zone, summer' => ['2026-07-01T10:00:00[Europe/Amsterdam]', ['20260701T100000', $amsterdam]],
			'offset wins, shown in the bracketed zone' => ['2026-03-01T10:00:00+02:00[Europe/Amsterdam]', ['20260301T090000', $amsterdam]],
			'zone identifier DateTime reads' => ['2026-03-01T10:00:00 Europe/Amsterdam', ['20260301T100000', $amsterdam]],
			'zone abbreviation is an offset' => ['2026-03-01T10:00:00 CET', ['20260301T090000Z', $utc]],
			'UTC identifier stays Z' => ['2026-03-01T10:00:00 UTC', ['20260301T100000Z', $utc]],
			'naive stays Z' => ['2026-03-01T10:00:00', ['20260301T100000Z', $utc]],
			'unknown bracketed zone is the placeholder' => ['2026-03-01T10:00:00[Mars/Base]', ['19700101T000000Z', $utc]],
		];
	}

	#[DataProvider('values')]
	public function testFormatDateValue(string $value, array $expected): void {
		$this->assertSame($expected, $this->transformer->formatDateValue($value, false));
	}

	public function testABracketedAllDayValueIsItsLocalDate(): void {
		$this->assertSame(['20260301', ['VALUE' => 'DATE']], $this->transformer->formatDateValue('2026-03-01T00:30:00[Europe/Amsterdam]', true));
	}

	/**
	 * @return array<string, array{string, array, array}>
	 */
	public static function starts(): array {
		$amsterdam = ['VALUE' => 'DATE-TIME', 'TZID' => 'Europe/Amsterdam'];
		return [
			'bracketed' => ['2026-03-01T10:00:00[Europe/Amsterdam]', ['20260301T100000', $amsterdam], ['20260301T110000', $amsterdam]],
			'identifier' => ['2026-03-01T10:00:00 Europe/Amsterdam', ['20260301T100000', $amsterdam], ['20260301T110000', $amsterdam]],
			'abbreviation' => ['2026-03-01T10:00:00 CET', ['20260301T090000Z', ['VALUE' => 'DATE-TIME']], ['20260301T100000Z', ['VALUE' => 'DATE-TIME']]],
		];
	}

	#[DataProvider('starts')]
	public function testWithoutAnEndTheEventLastsOneHourInTheSameZone(string $start, array $dtstart, array $dtend): void {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setTitle('Afspraken');
		$schema->setProperties(['start' => ['type' => 'string', 'format' => 'date-time']]);

		$object = new ObjectEntity();
		$object->setObject(['start' => $start, 'naam' => 'Overleg']);
		$object->setUuid('named-zone');
		$object->setRegister(5);

		$config = ['enabled' => true, 'dtstart' => 'start', 'titleTemplate' => '{naam}', 'allDay' => false];
		$vevent = $this->transformer->transform($object, new CalendarDefinition($schema, $config))['objects'][0];

		$this->assertSame($dtstart, $vevent['DTSTART']);
		$this->assertSame($dtend, $vevent['DTEND']);
	}
}
