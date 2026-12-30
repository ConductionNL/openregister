<?php

/**
 * When a `firesAt` date counts as passed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleFireMoment;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A date fires when the whole day has passed, a date-time at its own moment, and anything else never.
 */
class LifecycleFireMomentTest extends TestCase {

	/**
	 * A date fires at 00:00 of the next day in the given zone.
	 *
	 * @return void
	 */
	public function testADateFiresAtTheStartOfTheNextDay(): void {
		$moment = (new LifecycleFireMoment(zone: 'Europe/Amsterdam'))->of(value: ' 2027-03-15 ', format: 'date');

		self::assertNotNull(actual: $moment);
		self::assertSame(expected: '2027-03-16T00:00:00+01:00', actual: $moment->format(DATE_ATOM));
	}//end testADateFiresAtTheStartOfTheNextDay()

	/**
	 * A date-time fires at its own moment; one without an offset is read in the given zone.
	 *
	 * @return void
	 */
	public function testADateTimeFiresAtItsOwnMoment(): void {
		$fire = new LifecycleFireMoment(zone: 'Europe/Amsterdam');

		self::assertSame(expected: '2027-03-15T14:30:00+00:00', actual: $fire->of(value: '2027-03-15T14:30:00+00:00', format: 'date-time')?->format(DATE_ATOM));
		self::assertSame(expected: '2027-03-15T14:30:00+01:00', actual: $fire->of(value: '2027-03-15 14:30', format: 'date-time')?->format(DATE_ATOM));
	}//end testADateTimeFiresAtItsOwnMoment()

	/**
	 * Values that name no moment.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function noMoment(): array {
		return [
			'null' => [null, 'date'],
			'empty' => ['  ', 'date-time'],
			'number' => [20270315, 'date'],
			'not a date' => ['someday', 'date-time'],
			'date-time in a date field' => ['2027-03-15T10:00:00Z', 'date'],
			'impossible date' => ['2027-02-30x', 'date'],
		];
	}//end noMoment()

	/**
	 * A value that names no moment arms nothing.
	 *
	 * @param mixed       $value  The property value.
	 * @param string|null $format The property's format.
	 *
	 * @return void
	 */
	#[DataProvider('noMoment')]
	public function testAValueThatNamesNoMomentGivesNull(mixed $value, ?string $format): void {
		self::assertNull(actual: (new LifecycleFireMoment(zone: 'Europe/Amsterdam'))->of(value: $value, format: $format));
	}//end testAValueThatNamesNoMomentGivesNull()

	/**
	 * Built the way Nextcloud's container builds it (no zone, the config injected), a `date`
	 * fires at the start of the next day in the instance's `default_timezone`, not in UTC.
	 *
	 * @return void
	 */
	public function testWithoutAZoneTheInstanceDefaultTimeZoneIsRead(): void {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->with('default_timezone', '')->willReturn('Europe/Amsterdam');

		$moment = (new LifecycleFireMoment(config: $config))->of(value: '2027-03-15', format: 'date');

		self::assertSame(expected: '2027-03-16T00:00:00+01:00', actual: $moment?->format('c'));
	}//end testWithoutAZoneTheInstanceDefaultTimeZoneIsRead()

	/**
	 * An unset or unknown instance zone falls back to the server's zone instead of failing.
	 *
	 * @return void
	 */
	public function testAnUnsetOrUnknownInstanceZoneFallsBackToTheServerZone(): void {
		$server = date_default_timezone_get();
		foreach (['', 'Not/AZone'] as $configured) {
			$config = $this->createMock(originalClassName: IConfig::class);
			$config->method('getSystemValueString')->willReturn($configured);

			$moment = (new LifecycleFireMoment(config: $config))->of(value: '2027-03-15', format: 'date');

			self::assertSame(expected: $server, actual: $moment?->getTimezone()->getName(), message: 'configured zone: "'.$configured.'"');
		}
	}//end testAnUnsetOrUnknownInstanceZoneFallsBackToTheServerZone()
}//end class
