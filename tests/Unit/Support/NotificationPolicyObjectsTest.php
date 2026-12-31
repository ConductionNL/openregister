<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: PreferenceLookup::applyLayer (a
 * layer overrides enabled and narrows channels to the allowed set),
 * NotificationChannelPolicy::isChannelEnabled (the kill switch per
 * channel, unreadable config fails open), OptOutQuestion::forAddresses,
 * ScheduledFilterPosition (clause, nested, testing, field, message,
 * error), ReminderProgress::fromState, SubscriptionKey::scopeColumns and
 * CoalesceBucket.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Db\NotificationDedupeState;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Db\SubscriptionKey;
use OCA\OpenRegister\Notifications\Service\Notification\CoalesceBucket;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicy;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutQuestion;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceLookup;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterPosition;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\PreferenceLookup::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicy::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\OptOutQuestion::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterPosition::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Db\ReminderProgress::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Db\SubscriptionKey::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\CoalesceBucket::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\NotificationDedupeState::class)]
final class NotificationPolicyObjectsTest extends TestCase {

	private const BASE = ['enabled' => true, 'channels' => ['notification', 'email']];

	public function testALayerOverridesAndNarrows(): void {
		$lookup = new PreferenceLookup('zaak', 'assigned', ['user'], ['notification', 'email']);

		$this->assertSame(
			['enabled' => false, 'channels' => ['email'], 'source' => 'user', 'scope' => 'schema'],
			$lookup->applyLayer(self::BASE, ['value' => ['enabled' => false, 'channels' => ['talk', 'email']], 'layer' => 'user', 'scope' => 'schema'])
		);
		$this->assertSame(
			['enabled' => true, 'channels' => ['notification', 'email'], 'source' => 'group', 'scope' => 'global'],
			$lookup->applyLayer(self::BASE, ['value' => ['channels' => 'email'], 'layer' => 'group', 'scope' => 'global'])
		);
		$this->assertSame(
			[],
			$lookup->applyLayer(self::BASE, ['value' => ['channels' => []], 'layer' => 'user', 'scope' => 'schema'])['channels']
		);
	}

	public function testWithoutAnAllowListTheLayerChannelsStand(): void {
		$lookup = new PreferenceLookup('zaak', 'assigned', [], null);

		$found = ['value' => ['enabled' => 1, 'channels' => ['talk']], 'layer' => 'admin', 'scope' => 'register'];
		$result = $lookup->applyLayer(['enabled' => false, 'channels' => []], $found);
		$this->assertTrue($result['enabled']);
		$this->assertSame(['talk'], $result['channels']);
	}

	private function policy(mixed $value, ?LoggerInterface $logger=null): NotificationChannelPolicy {
		$config = $this->createMock(IAppConfig::class);
		if ($value instanceof \Throwable) {
			$config->method('getValueString')->willThrowException($value);
		} else {
			$config->method('getValueString')->willReturnCallback(
				static function (string $app, string $key, string $default) use ($value): string {
					if ($app === 'openregister' && $key === 'notification_channel_web_push_enabled') {
						return $value;
					}

					return $default;
				}
			);
		}

		return new NotificationChannelPolicy($config, ($logger ?? $this->createMock(LoggerInterface::class)));
	}

	public function testTheKillSwitchSilencesAChannel(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with($this->stringContains('channel "web-push" silenced'));

		$this->assertFalse($this->policy('false', $logger)->isChannelEnabled('web-push'));
		$this->assertFalse($this->policy('0')->isChannelEnabled('web-push'));
	}

	public function testAChannelIsOnUnlessSwitchedOff(): void {
		$this->assertTrue($this->policy('true')->isChannelEnabled('web-push'));
		$this->assertTrue($this->policy('no')->isChannelEnabled('web-push'));
		$this->assertTrue($this->policy('false')->isChannelEnabled('email'));
		$this->assertTrue($this->policy(new RuntimeException('db down'))->isChannelEnabled('web-push'));
	}

	public function testAnOptOutQuestionForOtherAddresses(): void {
		$question = new OptOutQuestion('email', 'reminders', ['a@example.org'], 'c-1');
		$other = $question->forAddresses(['b@example.org']);

		$this->assertSame(['email', 'reminders', ['b@example.org'], 'c-1'], [$other->channel, $other->category, $other->addresses, $other->correlationId]);
		$this->assertSame(['a@example.org'], $question->addresses);
	}

	public function testAFilterPositionWalksTheFilter(): void {
		$root = new ScheduledFilterPosition('overdue', 'and', 0, 'and');

		$clause = $root->clause(2);
		$this->assertSame(['and[2]', 0, 'and'], [$clause->path, $clause->depth, $clause->key]);

		$nested = $clause->nested('or');
		$this->assertSame(['and[2].or', 1, 'or'], [$nested->path, $nested->depth, $nested->key]);

		$testing = $nested->testing('status');
		$this->assertSame(['and[2].or', 1, 'status', 'overdue'], [$testing->path, $testing->depth, $testing->key, $testing->ruleKey]);

		$this->assertSame('trigger.filter.and[2].or', $testing->field());
		$this->assertSame('trigger.filter.and[2].or.status', $testing->field('.status'));
		$this->assertSame('Notification "overdue" trigger.filter.and[2].or is too deep.', $testing->message(' is too deep.'));
		$this->assertSame(
			['code' => 'filter_depth', 'ruleKey' => 'overdue', 'field' => 'f', 'value' => 3, 'message' => 'm'],
			$testing->error('filter_depth', ['field' => 'f', 'value' => 3, 'message' => 'm', 'extra' => 'dropped'])
		);
	}

	public function testReminderProgressFromAStoredState(): void {
		$this->assertNull(ReminderProgress::fromState(null));

		$state = new NotificationDedupeState();
		$state->setFingerprint('fp-1');
		$progress = ReminderProgress::fromState($state);
		$this->assertSame(['fp-1', 0, null], [$progress->fingerprint, $progress->sent, $progress->stopped]);

		$state->setReminderSent(3);
		$state->setReminderStopped('closed');
		$progress = ReminderProgress::fromState($state);
		$this->assertSame([3, 'closed'], [$progress->sent, $progress->stopped]);
	}

	public function testASubscriptionKeyScopesByRegisterAndSchema(): void {
		$this->assertSame(['register_id' => 1, 'schema_id' => 2], (new SubscriptionKey('jan', 1, 2))->scopeColumns());
		$this->assertSame(['register_id' => null, 'schema_id' => null], (new SubscriptionKey('jan', null, null))->scopeColumns());
	}

	public function testACoalesceBucketKeyAndMessage(): void {
		$bucket = new CoalesceBucket('rule-1', 'jan');

		$this->assertSame('coalesce:'.sha1('rule-1|jan'), $bucket->key());
		$this->assertNotSame($bucket->key(), (new CoalesceBucket('rule-2', 'jan'))->key());
		$this->assertSame(
			'[NotificationCoalescer] silenced rule="rule-1" recipient="jan" count=4 windowSeconds=600',
			$bucket->silencedMessage(4, 600)
		);
	}
}
