<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The DSAR register's advance-reminder rule fires once, when a case enters the reminder tier.
 *
 * The rule is read from lib/Settings/data_subject_request_register.json and run through the
 * real trigger matcher, so a change to the declared trigger or to the matcher fails here.
 *
 * @spec openspec/specs/dsar-deadline-tracking/spec.md#scenario-advance-reminder-fires-as-the-deadline-approaches
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher;
use PHPUnit\Framework\TestCase;

/**
 * The advance-reminder rule of the dataSubjectRequest schema, evaluated tick by tick.
 */
class DsarAdvanceReminderTriggerTest extends TestCase {

	/**
	 * @return array<string, mixed> The declared advance-reminder rule.
	 */
	private function reminderRule(): array {
		$path     = __DIR__ . '/../../../lib/Settings/data_subject_request_register.json';
		$register = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$rules    = $register['components']['schemas']['dataSubjectRequest']['x-openregister-notifications'] ?? [];

		$this->assertArrayHasKey('deadlineAdvanceReminder', $rules, 'the schema declares an advance reminder');

		return $rules['deadlineAdvanceReminder'];
	}//end reminderRule()

	/**
	 * Whether the rule fires for a case whose tier moved from one value to another.
	 *
	 * @param string|null $before The tier on the previous tick.
	 * @param string|null $after  The tier on this tick.
	 *
	 * @return bool
	 */
	private function fires(?string $before, ?string $after): bool {
		$matcher = new NotificationTriggerMatcher(
			trigger: 'calculatedChange',
			context: [
				'_oldData' => ['escalationTier' => $before],
				'_newData' => ['escalationTier' => $after],
			]
		);

		return $matcher->matches($this->reminderRule()['trigger']);
	}//end fires()

	public function testACaseCrossingIntoTheReminderTierFiresTheReminder(): void {
		$this->assertTrue($this->fires(before: 'none', after: 'reminder'));
		$this->assertTrue($this->fires(before: null, after: 'reminder'));
	}//end testACaseCrossingIntoTheReminderTierFiresTheReminder()

	public function testALaterTickInTheSameTierDoesNotFireAgain(): void {
		$this->assertFalse($this->fires(before: 'reminder', after: 'reminder'));
	}//end testALaterTickInTheSameTierDoesNotFireAgain()

	public function testOtherTiersDoNotFireTheReminder(): void {
		$this->assertFalse($this->fires(before: 'none', after: 'none'));
		$this->assertFalse($this->fires(before: 'reminder', after: 'escalation'));
		$this->assertFalse($this->fires(before: 'escalation', after: 'breached'));
	}//end testOtherTiersDoNotFireTheReminder()

	public function testTheReminderGoesToTheCaseHandler(): void {
		$rule = $this->reminderRule();

		$this->assertTrue($rule['enabled']);
		$this->assertSame([['kind' => 'field', 'field' => 'handler']], $rule['recipients']);
		$this->assertSame(['nc-notification'], $rule['channels']);
	}//end testTheReminderGoesToTheCaseHandler()
}//end class
