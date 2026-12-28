<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Notifications\BackgroundJob\ReminderHit;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFire;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledObjectSources;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledScanTables;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderPlan;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterEvaluator;
use OCA\OpenRegister\Service\Flow\Timer\BusinessTime;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The reminder's stop condition, evaluated against the object the rule matched.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class ScheduledObjectSourcesStopTest extends TestCase {

	/**
	 * @return array<string, array{0: array<string, mixed>|null, 1: string, 2: bool}>
	 */
	public static function cases(): array {
		return [
			'the condition holds'       => [['status' => 'closed'], 'closed', true],
			'the condition does not'    => [['status' => 'closed'], 'open', false],
			'no stop condition at all'  => [null, 'closed', false],
		];
	}//end cases()

	#[DataProvider('cases')]
	public function testStopHoldsOnlyWhenTheConditionMatchesTheObject(?array $stopWhen, string $status, bool $expected): void {
		$sources = new ScheduledObjectSources(
			new ScheduledScanTables($this->createMock(SchemaMapperInterface::class), $this->createMock(MagicObjectFinderInterface::class)),
			new ScheduledFilterEvaluator(logger: $this->createMock(LoggerInterface::class))
		);
		$reminder = ['anchor' => 'requestedOn', 'offset' => ['value' => 7, 'unit' => 'calendarDays']];
		if ($stopWhen !== null) {
			$reminder['stopWhen'] = $stopWhen;
		}

		$plan = new ReminderPlan(reminder: $reminder, time: new BusinessTime(calendars: $this->createMock(WorkingCalendarService::class), calculator: new SlaCalculator()));
		$schema = new Schema();
		$schema->setId(7);
		$fire   = new ScheduledFire(schema: $schema, name: 'chase', trigger: ['type' => 'scheduled', 'intervalSec' => 60], nowDt: new DateTimeImmutable('2027-03-16T06:00:00Z'));
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject(['requestedOn' => '2027-03-01', 'status' => $status]);

		$this->assertSame($expected, $sources->stopHolds(plan: $plan, hit: new ReminderHit(fire: $fire, object: $object)));
	}//end testStopHoldsOnlyWhenTheConditionMatchesTheObject()
}//end class
