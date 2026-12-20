<?php

/**
 * The scheduled notification job's rule predicates: which triggers it schedules, which filters are time windows.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob;

use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFireFingerprint;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationJob;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Characterises the private predicates the job's scan relies on.
 */
class ScheduledNotificationJobPredicatesTest extends TestCase {

	/**
	 * Call a private method of a job built without its collaborators; the predicates use none.
	 *
	 * @param string       $method    The method.
	 * @param array<mixed> $arguments Its named arguments.
	 *
	 * @return mixed What it returns.
	 */
	private function call(string $method, array $arguments): mixed {
		$class = new ReflectionClass(ScheduledNotificationJob::class);
		$job   = $class->newInstanceWithoutConstructor();

		return $class->getMethod($method)->invokeArgs($job, $arguments);
	}//end call()

	/**
	 * A rule is scheduled only with a `scheduled` trigger of at least a minute.
	 *
	 * @return void
	 */
	public function testOnlyAScheduledTriggerOfAMinuteOrMoreIsScheduled(): void {
		$trigger = ['type' => 'scheduled', 'intervalSec' => 60];
		$this->assertSame($trigger, $this->call('scheduledTrigger', ['spec' => ['trigger' => $trigger]]));
		$this->assertNull($this->call('scheduledTrigger', ['spec' => ['trigger' => ['type' => 'scheduled', 'intervalSec' => 59]]]));
		$this->assertNull($this->call('scheduledTrigger', ['spec' => ['trigger' => ['type' => 'scheduled']]]));
		$this->assertNull($this->call('scheduledTrigger', ['spec' => ['trigger' => ['type' => 'created', 'intervalSec' => 3600]]]));
		$this->assertNull($this->call('scheduledTrigger', ['spec' => ['trigger' => 'scheduled']]));
		$this->assertNull($this->call('scheduledTrigger', ['spec' => 'not a rule']));
	}//end testOnlyAScheduledTriggerOfAMinuteOrMoreIsScheduled()

	/**
	 * Only named fields whose condition uses a time-window operator are window filters.
	 *
	 * @return void
	 */
	public function testOnlyNamedFieldsWithATimeWindowOperatorAreWindowFilters(): void {
		$trigger = [
			'filter' => [
				'dueAt' => ['operator' => 'withinNext', 'value' => 'PT24H'],
				'createdAt' => ['operator' => 'olderThan', 'value' => 'P30D'],
				'status' => ['operator' => 'eq', 'value' => 'open'],
				'' => ['operator' => 'withinNext', 'value' => 'PT1H'],
				0 => ['operator' => 'withinNext', 'value' => 'PT1H'],
				'note' => 'withinNext',
				'object' => new \stdClass(),
			],
		];

		$this->assertSame(['dueAt', 'createdAt'], (new \ReflectionMethod(objectOrMethod: ScheduledFireFingerprint::class, method: 'windowFilterFields'))->invokeArgs(object: new ScheduledFireFingerprint(), args: ['trigger' => $trigger]));
	}//end testOnlyNamedFieldsWithATimeWindowOperatorAreWindowFilters()
}//end class
