<?php

/**
 * A noteAdded rule matches on the note's visibility, when it declares one.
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher
 * @uses   \OCA\OpenRegister\Notifications\Service\Notification\NotificationCreatedFilter
 */
final class NotificationTriggerMatcherNoteVisibilityTest extends TestCase {

	/**
	 * Rule declaration, note context, whether the rule fires.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		return [
			'no visibility declared, any note' => [['type' => 'noteAdded'], ['visibility' => 'internal'], true],
			'no visibility declared, none known' => [['type' => 'noteAdded'], [], true],
			'same visibility' => [['type' => 'noteAdded', 'visibility' => 'public'], ['visibility' => 'public'], true],
			'other visibility' => [['type' => 'noteAdded', 'visibility' => 'public'], ['visibility' => 'internal'], false],
			'note visibility unknown' => [['type' => 'noteAdded', 'visibility' => 'public'], [], false],
			'note visibility empty' => [['type' => 'noteAdded', 'visibility' => ''], ['visibility' => ''], false],
			'note visibility not a string' => [['type' => 'noteAdded', 'visibility' => 'public'], ['visibility' => ['public']], false],
			'declared visibility not a string' => [['type' => 'noteAdded', 'visibility' => ['public']], ['visibility' => 'public'], false],
			'declared null' => [['type' => 'noteAdded', 'visibility' => null], ['visibility' => 'public'], false],
		];
	}//end cases()

	#[DataProvider('cases')]
	public function testANoteRuleFiresOnlyForItsVisibility(array $rule, array $context, bool $fires): void {
		$this->assertSame($fires, (new NotificationTriggerMatcher(trigger: 'noteAdded', context: $context))->matches(triggerSpec: $rule));
	}//end testANoteRuleFiresOnlyForItsVisibility()

	public function testAVisibilityOnAnotherTriggerIsNotChecked(): void {
		$matcher = new NotificationTriggerMatcher(trigger: 'deleted', context: ['visibility' => 'internal']);

		$this->assertTrue($matcher->matches(triggerSpec: ['type' => 'deleted', 'visibility' => 'public']));
	}//end testAVisibilityOnAnotherTriggerIsNotChecked()
}//end class
