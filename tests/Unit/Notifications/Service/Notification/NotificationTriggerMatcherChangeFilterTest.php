<?php

/**
 * A trigger filter narrows updated and transition rules, not only created ones.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher;
use PHPUnit\Framework\TestCase;

/**
 * The filter is read against the object's data after the change.
 *
 * @spec openspec/changes/notification-filter-on-change-triggers/specs/notificatie-engine/spec.md#requirement-a-trigger-filter-narrows-updated-and-transition-rules
 */
final class NotificationTriggerMatcherChangeFilterTest extends TestCase {

	private const CALLBACKS_ONLY = ['field' => 'type', 'value' => 'callbackRequest'];

	/**
	 * A status change to completed on an object of the given kind.
	 *
	 * @param string $type The task kind.
	 *
	 * @return array<string, mixed>
	 */
	private static function completed(string $type): array {
		return [
			'_data' => ['type' => $type, 'status' => 'completed'],
			'_newData' => ['type' => $type, 'status' => 'completed'],
			'_oldData' => ['type' => $type, 'status' => 'in_progress'],
			'_types' => ['type' => 'string', 'status' => 'string'],
		];
	}

	/**
	 * @spec openspec/changes/notification-filter-on-change-triggers/specs/notificatie-engine/spec.md#scenario-a-completed-callback-request-fires-a-completed-follow-up-task-does-not
	 *
	 * @return void
	 */
	public function testAFilteredUpdatedRuleFiresForTheMatchingKindOnly(): void {
		$rule = [
			'type' => 'updated',
			'condition' => ['field' => 'status', 'operator' => 'equals', 'value' => 'completed'],
			'filter' => self::CALLBACKS_ONLY,
		];

		$this->assertTrue((new NotificationTriggerMatcher(trigger: 'updated', context: self::completed('callbackRequest')))->matches($rule));
		$this->assertFalse((new NotificationTriggerMatcher(trigger: 'updated', context: self::completed('followUpTask')))->matches($rule));
	}

	public function testTheConditionStillHoldsBesideTheFilter(): void {
		$rule = [
			'type' => 'updated',
			'condition' => ['field' => 'status', 'operator' => 'equals', 'value' => 'expired'],
			'filter' => self::CALLBACKS_ONLY,
		];

		$this->assertFalse((new NotificationTriggerMatcher(trigger: 'updated', context: self::completed('callbackRequest')))->matches($rule));
	}

	/**
	 * @spec openspec/changes/notification-filter-on-change-triggers/specs/notificatie-engine/spec.md#scenario-a-transition-rule-fires-only-for-the-filtered-kind
	 *
	 * @return void
	 */
	public function testAFilteredTransitionRuleFiresForTheMatchingKindOnly(): void {
		$rule = ['type' => 'transition', 'action' => 'complete', 'filter' => self::CALLBACKS_ONLY];
		$context = static fn (string $type): array => ['action' => 'complete', '_data' => ['type' => $type], '_types' => ['type' => 'string']];

		$this->assertTrue((new NotificationTriggerMatcher(trigger: 'transition', context: $context('callbackRequest')))->matches($rule));
		$this->assertFalse((new NotificationTriggerMatcher(trigger: 'transition', context: $context('informationRequest')))->matches($rule));
	}

	public function testRulesWithoutAFilterFireAsBefore(): void {
		$updated = ['type' => 'updated', 'condition' => ['field' => 'status', 'operator' => 'equals', 'value' => 'completed']];
		$transition = ['type' => 'transition', 'action' => 'complete'];

		$this->assertTrue((new NotificationTriggerMatcher(trigger: 'updated', context: self::completed('followUpTask')))->matches($updated));
		$this->assertTrue((new NotificationTriggerMatcher(trigger: 'transition', context: ['action' => 'complete']))->matches($transition));
		$this->assertTrue((new NotificationTriggerMatcher(trigger: 'updated', context: []))->matches(['type' => 'updated']));
	}
}//end class
