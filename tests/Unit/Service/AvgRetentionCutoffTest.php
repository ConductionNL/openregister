<?php

declare(strict_types=1);

/**
 * The AVG retention cut-off is the reference time minus the bewaartermijn.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Service\AvgRetentionService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Cut-off arithmetic and its place in the per-activity summary.
 *
 * @spec openspec/specs/retention-management/spec.md#scenario-cut-off-is-computed-as-now-minus-bewaartermijn
 */
class AvgRetentionCutoffTest extends TestCase {

	public function testTenYearsBackFromTheReferenceTime(): void {
		$now = new DateTime('2026-05-24T00:00:00Z');

		$cutoff = $this->cutoff(now: $now, duration: 'P10Y');

		self::assertNotNull($cutoff);
		self::assertSame('2016-05-24T00:00:00+00:00', $cutoff->format('c'));
		self::assertSame('2026-05-24T00:00:00+00:00', $now->format('c'), 'the reference time is left alone');
	}

	public function testDaysAndMonthsAreSubtractedToo(): void {
		$now = new DateTime('2026-05-24T00:00:00Z');

		self::assertSame('2026-04-24T00:00:00+00:00', $this->cutoff(now: $now, duration: 'P30D')?->format('c'));
		self::assertSame('2025-11-24T00:00:00+00:00', $this->cutoff(now: $now, duration: 'P6M')?->format('c'));
	}

	public function testAPeriodThatIsNoDurationHasNoCutoff(): void {
		self::assertNull($this->cutoff(now: new DateTime('2026-05-24T00:00:00Z'), duration: 'ten years'));
	}

	public function testTheSummaryCarriesTheCutoffInIsoForm(): void {
		$activity = new Verwerkingsactiviteit();
		$activity->setUuid('act-1');
		$activity->setName('Vergunningverlening');
		$activity->setRetentionPeriod('P10Y');
		$cutoff = new DateTime('2016-05-24T00:00:00', new DateTimeZone('UTC'));

		$head = $this->invoke(method: 'activityHead', arguments: [$activity, $cutoff]);

		self::assertSame(
			['uuid' => 'act-1', 'name' => 'Vergunningverlening', 'retentionPeriod' => 'P10Y', 'cutoff' => '2016-05-24T00:00:00+00:00'],
			$head
		);
	}

	private function cutoff(DateTime $now, string $duration): ?DateTime {
		return $this->invoke(method: 'computeCutoff', arguments: [$now, $duration]);
	}

	/**
	 * Call a private method of the service without its collaborators: neither method reads one.
	 *
	 * @param string $method The method.
	 * @param array<int, mixed> $arguments The arguments.
	 *
	 * @return mixed
	 */
	private function invoke(string $method, array $arguments): mixed {
		$class = new ReflectionClass(AvgRetentionService::class);
		return $class->getMethod($method)->invokeArgs($class->newInstanceWithoutConstructor(), $arguments);
	}
}//end class
