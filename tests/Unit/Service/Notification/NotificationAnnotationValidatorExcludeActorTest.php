<?php

/**
 * Unit tests for `excludeActor` on a recipients entry.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-recipient-entry-may-leave-out-the-user-who-caused-the-event
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationAnnotationValidator;
use PHPUnit\Framework\TestCase;

/**
 * `excludeActor` is a boolean; anything else is refused when the schema is saved.
 *
 * @coversDefaultClass \OCA\OpenRegister\Notifications\Service\Notification\NotificationAnnotationValidator
 */
class NotificationAnnotationValidatorExcludeActorTest extends TestCase {

	/**
	 * A schema carrying one rule with the given recipients block.
	 *
	 * @param array<int, mixed> $recipients The recipients declaration.
	 *
	 * @return array<string, mixed> The schema definition.
	 */
	private static function schemaWith(array $recipients): array {
		return [
			'x-openregister-notifications' => [
				'taskAssigned' => [
					'trigger' => ['type' => 'created'],
					'recipients' => $recipients,
					'channels' => ['nc-notification'],
					'subject' => 'A task was assigned to you',
				],
			],
			'properties' => ['assignee' => ['type' => 'string']],
		];
	}//end schemaWith()

	/**
	 * True and false are accepted, on a kind entry and on a watchers block.
	 *
	 * @return void
	 */
	public function testBooleanIsAccepted(): void {
		$validator = new NotificationAnnotationValidator();
		foreach ([true, false] as $flag) {
			$errors = $validator->validate(self::schemaWith(recipients: [
				['kind' => 'field', 'field' => 'assignee', 'excludeActor' => $flag],
				['watchers' => true, 'excludeActor' => $flag],
			]));

			$this->assertSame([], $errors);
		}
	}//end testBooleanIsAccepted()

	/**
	 * A string where a boolean was meant is refused.
	 *
	 * @return void
	 */
	public function testNonBooleanIsRejected(): void {
		$errors = (new NotificationAnnotationValidator())->validate(self::schemaWith(recipients: [
			['kind' => 'field', 'field' => 'assignee', 'excludeActor' => 'yes'],
		]));

		$this->assertContains('notification-recipient-exclude-actor-not-boolean', array_column($errors, 'code'));
	}//end testNonBooleanIsRejected()
}//end class
