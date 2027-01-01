<?php

/**
 * Unit test for ReminderDecision.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use DateTimeImmutable;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderDecision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Notifications\Db\ReminderProgress::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ReminderDecision::class)]
class ReminderDecisionTest extends TestCase {

	public function testTheKindsAreDistinct(): void {
		$kinds = [
			ReminderDecision::NO_ANCHOR,
			ReminderDecision::WAIT,
			ReminderDecision::DUE,
			ReminderDecision::DONE,
			ReminderDecision::STOPPED,
		];

		$this->assertSame($kinds, array_values(array_unique($kinds)));
	}

	public function testADecisionWithOnlyAKindHasNoProgressNoDueTimeAndIsNotRearmed(): void {
		$decision = new ReminderDecision(ReminderDecision::NO_ANCHOR);

		$this->assertSame(ReminderDecision::NO_ANCHOR, $decision->kind);
		$this->assertNull($decision->progress);
		$this->assertFalse($decision->rearmed);
		$this->assertNull($decision->dueAt);
	}

	public function testTheDecisionKeepsItsProgressRearmFlagAndDueTime(): void {
		$progress = new ReminderProgress(fingerprint: 'fp-1', sent: 2);
		$dueAt    = new DateTimeImmutable('2026-12-30T09:00:00+00:00');

		$decision = new ReminderDecision(ReminderDecision::DUE, $progress, true, $dueAt);

		$this->assertSame(ReminderDecision::DUE, $decision->kind);
		$this->assertSame($progress, $decision->progress);
		$this->assertTrue($decision->rearmed);
		$this->assertSame($dueAt, $decision->dueAt);
	}

	public function testWithoutProgressTheFirstReminderIsNumberOne(): void {
		$this->assertSame(1, (new ReminderDecision(ReminderDecision::DUE))->sequence());
	}

	public function testWithNothingSentYetTheNextReminderIsNumberOne(): void {
		$decision = new ReminderDecision(ReminderDecision::DUE, new ReminderProgress(fingerprint: 'fp-2'));

		$this->assertSame(1, $decision->sequence());
	}

	public function testTheNextReminderFollowsTheNumberAlreadySent(): void {
		$decision = new ReminderDecision(ReminderDecision::DUE, new ReminderProgress(fingerprint: 'fp-3', sent: 3));

		$this->assertSame(4, $decision->sequence());
	}

	public function testTheSequenceFollowsProgressAfterASend(): void {
		$progress = (new ReminderProgress(fingerprint: 'fp-4', sent: 1))->sentAs(2);

		$this->assertSame(3, (new ReminderDecision(ReminderDecision::WAIT, $progress))->sequence());
	}
}//end class
