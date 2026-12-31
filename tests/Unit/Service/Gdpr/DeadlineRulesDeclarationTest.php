<?php

/**
 * Pins the declared deadline notification rules on `dataSubjectRequest`.
 *
 * The temporal sweep re-materialises `escalationTier` through the write path
 * (TemporalCalculationSweepServiceTest); these rules turn the tier crossings it
 * writes into notifications. Each trigger is run through the real
 * {@see NotificationTriggerMatcher}, so a declaration that reads right but never
 * matches fails here.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher;
use OCA\OpenRegister\Service\Gdpr\PrivacyOfficerRecipientResolver;
use PHPUnit\Framework\TestCase;

/**
 * Declaration and boundary behaviour of `deadlineAdvanceReminder` and `deadlineBreach`.
 */
final class DeadlineRulesDeclarationTest extends TestCase {

	/**
	 * The register file the rules ship in.
	 */
	private const REGISTER_FILE = __DIR__.'/../../../../lib/Settings/data_subject_request_register.json';

	/**
	 * One declared rule of the `dataSubjectRequest` schema.
	 *
	 * @param string $name The rule name.
	 *
	 * @return array<string, mixed>
	 */
	private static function rule(string $name): array {
		$json = file_get_contents(self::REGISTER_FILE);
		self::assertIsString($json);
		$register = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
		$rules    = ($register['components']['schemas']['dataSubjectRequest']['x-openregister-notifications'] ?? []);
		self::assertArrayHasKey($name, $rules);

		return $rules[$name];
	}//end rule()

	/**
	 * Whether a rule fires for one sweep write of `escalationTier`.
	 *
	 * @param string      $name The rule name.
	 * @param string|null $from The stored tier before the write, or null when unset.
	 * @param string      $to   The tier the sweep writes.
	 *
	 * @return bool
	 */
	private static function fires(string $name, ?string $from, string $to): bool {
		$old = [];
		if ($from !== null) {
			$old['escalationTier'] = $from;
		}

		$matcher = new NotificationTriggerMatcher(trigger: 'calculatedChange', context: ['_oldData' => $old, '_newData' => ['escalationTier' => $to]]);

		return $matcher->matches(triggerSpec: self::rule(name: $name)['trigger']);
	}//end fires()

	/**
	 * Crossing into the reminder tier notifies the case handler once; staying there does not.
	 *
	 * @spec openspec/specs/dsar-deadline-escalation/spec.md#scenario-untouched-case-crosses-the-reminder-tier
	 *
	 * @return void
	 */
	public function testCrossingIntoReminderNotifiesTheHandlerOnce(): void {
		$rule = self::rule(name: 'deadlineAdvanceReminder');
		self::assertTrue($rule['enabled'] ?? true);
		self::assertSame('escalationTier', $rule['trigger']['field']);
		self::assertSame([['kind' => 'field', 'field' => 'handler']], $rule['recipients']);
		self::assertSame(['nc-notification'], $rule['channels']);

		self::assertTrue(self::fires(name: 'deadlineAdvanceReminder', from: 'on-track', to: 'reminder'));
		self::assertTrue(self::fires(name: 'deadlineAdvanceReminder', from: null, to: 'reminder'), 'an unset tier counts as not yet reminded');
		self::assertFalse(self::fires(name: 'deadlineAdvanceReminder', from: 'reminder', to: 'reminder'), 'a rewrite inside the window must not re-notify');
		self::assertFalse(self::fires(name: 'deadlineAdvanceReminder', from: 'on-track', to: 'on-track'));
		self::assertFalse(self::fires(name: 'deadlineAdvanceReminder', from: 'reminder', to: 'escalation'));
	}//end testCrossingIntoReminderNotifiesTheHandlerOnce()

	/**
	 * Crossing into the breached tier notifies the handler and the pack's privacy officer once.
	 *
	 * @spec openspec/specs/dsar-deadline-escalation/spec.md#scenario-breach-notifies-handler-and-privacy-officer
	 *
	 * @return void
	 */
	public function testCrossingIntoBreachNotifiesHandlerAndPrivacyOfficerOnce(): void {
		$rule = self::rule(name: 'deadlineBreach');
		self::assertTrue($rule['enabled'] ?? true);
		self::assertSame('escalationTier', $rule['trigger']['field']);
		self::assertSame(
			[
				['kind' => 'field', 'field' => 'handler'],
				['kind' => 'expression', 'resolver' => PrivacyOfficerRecipientResolver::class],
			],
			$rule['recipients']
		);
		self::assertSame(['nc-notification'], $rule['channels']);

		self::assertTrue(self::fires(name: 'deadlineBreach', from: 'escalation', to: 'breached'));
		self::assertTrue(self::fires(name: 'deadlineBreach', from: 'reminder', to: 'breached'), 'a case that skipped a tier still breaches');
		self::assertFalse(self::fires(name: 'deadlineBreach', from: 'breached', to: 'breached'), 'a breached case must not re-notify on every sweep');
		self::assertFalse(self::fires(name: 'deadlineBreach', from: 'reminder', to: 'escalation'));
	}//end testCrossingIntoBreachNotifiesHandlerAndPrivacyOfficerOnce()
}//end class
