<?php

/**
 * The edges of VeventSearchShape's reader: stray lines, unknown zones, malformed properties.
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

use DateTimeZone;
use OCA\OpenRegister\Calendar\VeventSearchShape;
use PHPUnit\Framework\TestCase;

/**
 * Lines the reader cannot place are skipped without losing the event around them.
 */
class VeventSearchShapeEdgesTest extends TestCase {
	private VeventSearchShape $shape;

	protected function setUp(): void {
		parent::setUp();
		$this->shape = new VeventSearchShape();
	}

	public function testLinesOutsideAComponentAndAStrayEndAreSkipped(): void {
		$result = $this->shape->toSearchResult(
			[
				'END:VCALENDAR',
				'X-WR-CALNAME:outside any component',
				'BEGIN:VEVENT',
				'UID:u-edge',
				'SUMMARY:Zitting',
				'END:VEVENT',
			],
			'k'
		);

		$this->assertNotNull($result);
		$this->assertSame('u-edge', $result['id']);
		$this->assertSame(['UID' => ['u-edge', []], 'SUMMARY' => ['Zitting', []]], $result['objects'][0]);
	}

	public function testALineWithoutAColonAndAParameterWithoutAValueAreSkipped(): void {
		$result = $this->shape->toSearchResult(
			[
				'BEGIN:VEVENT',
				'UID:u-params',
				'NOT A PROPERTY',
				'DTSTART;X-FLAG;TZID=Europe/Amsterdam:20261020T093000',
				'END:VEVENT',
			],
			'k'
		);

		$this->assertNotNull($result);
		$vevent = $result['objects'][0];
		$this->assertSame(['20261020T093000', ['TZID' => 'Europe/Amsterdam']], $vevent['DTSTART']);
		$this->assertSame(['UID', 'DTSTART'], array_keys($vevent));
	}

	public function testAnUnknownTzidReadsTheTenantZone(): void {
		$span = $this->shape->span(
			[
				'DTSTART' => ['20261020T093000', ['TZID' => 'Mars/Olympus_Mons']],
				'DTEND' => ['20261020T103000', ['TZID' => 'Mars/Olympus_Mons']],
			],
			new DateTimeZone('Europe/Amsterdam')
		);

		$this->assertNotNull($span);
		$this->assertSame('2026-10-20T09:30:00+02:00', $span['start']->format(DATE_ATOM));
		$this->assertSame('2026-10-20T10:30:00+02:00', $span['end']->format(DATE_ATOM));
	}

	public function testAColonOrSemicolonInsideQuotesBelongsToTheParameter(): void {
		$result = $this->shape->toSearchResult(
			[
				'BEGIN:VEVENT',
				'UID:u-quoted',
				'ORGANIZER;CN="Doe; J: griffie":mailto:griffie@example.org',
				'X-OPEN;CN="never closed:value',
				'END:VEVENT',
			],
			'k'
		);

		$this->assertNotNull($result);
		$vevent = $result['objects'][0];
		$this->assertSame(['mailto:griffie@example.org', ['CN' => 'Doe; J: griffie']], $vevent['ORGANIZER']);
		$this->assertSame(['UID', 'ORGANIZER'], array_keys($vevent));
	}

	public function testEightDigitsWithoutAValueParameterReadAsADate(): void {
		$span = $this->shape->span(['DTSTART' => ['20261020', []]], new DateTimeZone('Europe/Amsterdam'));

		$this->assertNotNull($span);
		$this->assertSame('2026-10-20T00:00:00+02:00', $span['start']->format(DATE_ATOM));
		$this->assertSame('2026-10-20T00:00:00+02:00', $span['end']->format(DATE_ATOM));
	}

	public function testADateThatIsNoPairOrHasNoTextIsUnreadable(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');

		$this->assertNull($this->shape->span(['DTSTART' => '20261020'], $zone));
		$this->assertNull($this->shape->span(['DTSTART' => [20261020, []]], $zone));
		$this->assertNull($this->shape->span([], $zone));
	}
}
