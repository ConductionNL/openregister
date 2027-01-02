<?php

/**
 * The `sms` channel of the declarative notification dispatcher: opt-in, sent to the number
 * the object holds, skipped without one while the rule's other channels still deliver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCA\OpenRegister\Notifications\Service\Notification\AppIntegrations;
use OCA\OpenRegister\Notifications\Service\Notification\ChannelSet;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryHold;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryLedger;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchGates;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSender;
use OCA\OpenRegister\Notifications\Service\Notification\MessageRendering;
use OCA\OpenRegister\Notifications\Service\Notification\NcNotificationSender;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceService;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientDelivery;
use OCA\OpenRegister\Notifications\Service\Notification\RuleAudience;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Notifications\Service\Notification\SmsRequest;
use OCA\OpenRegister\Notifications\Service\Notification\SmsSender;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSender;
use OCP\Activity\IManager as IActivityManager;
use OCP\Http\Client\IClientService;
use OCP\IGroupManager;
use OCP\IServerContainer;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleFiring::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\AppIntegrations::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ChannelSet::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DeliveryHold::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DeliveryLedger::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DispatchGates::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\MessageRendering::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RecipientDelivery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleAudience::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\TalkSender::class)]
class AnnotationNotificationDispatcherSmsChannelTest extends TestCase {
	/**
	 * What the SMS sender received, as `[source, phone, text]`.
	 *
	 * @var list<array{0: string, 1: string, 2: string}>
	 */
	private array $smsSent = [];

	/**
	 * The e-mails sent, as `[uid, subject]`.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $mailSent = [];

	private function dispatcher(string $smsOutcome = SmsSender::OUTCOME_DISPATCHED, bool $withSender = true, ?NotificationPreferenceService $preferences = null): AnnotationNotificationDispatcher {
		$this->smsSent = [];
		$this->mailSent = [];

		$sms = $this->createMock(SmsSender::class);
		$sms->method('send')->willReturnCallback(
			function (SmsRequest $sms) use ($smsOutcome): string {
				$this->smsSent[] = [$sms->source, $sms->phone, $sms->text];
				if ($sms->phone === '') {
					return SmsSender::OUTCOME_SKIPPED;
				}

				return $smsOutcome;
			}
		);

		$email = $this->createMock(EmailSender::class);
		$email->method('send')->willReturnCallback(
			function (string $uid, string $subject, string $body): string {
				$this->mailSent[] = [$uid, $subject];
				return EmailSender::OUTCOME_DISPATCHED;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);

		return new AnnotationNotificationDispatcher(
			channels: new ChannelSet(
				ncSender: $this->createMock(NcNotificationSender::class),
				emailSender: $email,
				talkSender: new TalkSender(httpClient: $this->createMock(IClientService::class), logger: $logger),
				activityManager: $this->createMock(IActivityManager::class),
				smsSender: ($withSender === true) ? $sms : null
			),
			gates: new DispatchGates(throttle: new DispatchThrottle(), deliveryHold: new DeliveryHold(), preferenceService: $preferences),
			integrations: new AppIntegrations(
				httpClient: $this->createMock(IClientService::class),
				serverContainer: $this->createMock(IServerContainer::class)
			),
			ledger: new DeliveryLedger(logger: $logger, historyMapper: null),
			audience: new RuleAudience(
				schemaMapper: $this->createMock(SchemaMapper::class),
				recipientResolver: new NotificationRecipientResolver(
					userManager: $this->createMock(IUserManager::class),
					groupManager: $this->createMock(IGroupManager::class),
					logger: $logger,
					serverContainer: $this->createMock(IServerContainer::class)
				)
			),
			rendering: new MessageRendering(templating: new NotificationTemplating(logger: $logger))
		);
	}//end dispatcher()

	/**
	 * @param array<string, mixed> $object The object's properties.
	 */
	private function firing(array $object, array $channels = ['sms']): RuleFiring {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-1');
		$entity->setObject($object);
		$schema = new Schema();
		$schema->setId(9);
		$schema->setSlug('meldingen');
		$spec = ['channels' => $channels, 'source' => 'cmcom-sms', 'phoneField' => 'phone'];
		$firing = new RuleFiring('r', $spec, $entity, $schema, [], 'created');
		$firing->channels = $channels;

		return $firing;
	}//end firing()

	private function delivery(array $channels, string $subject = 'Your case moved'): RecipientDelivery {
		$delivery = new RecipientDelivery('alice');
		$delivery->channels = $channels;
		$delivery->subject = $subject;

		return $delivery;
	}//end delivery()

	private function call(AnnotationNotificationDispatcher $dispatcher, string $method, mixed ...$args): mixed {
		$reflection = new ReflectionMethod($dispatcher, $method);

		return $reflection->invoke($dispatcher, ...$args);
	}//end call()

	public function testANotificationGoesOutAsSmsToTheNumberOnTheObject(): void {
		$dispatcher = $this->dispatcher();
		$firing = $this->firing(['phone' => ' +31612345678 ']);

		$this->call($dispatcher, 'emitToRecipient', $firing, $this->delivery(['sms']));

		$this->assertSame([['cmcom-sms', '+31612345678', 'Your case moved']], $this->smsSent);
		$this->assertSame(['sms' => ['sent' => 1, 'failed' => 0]], $firing->tally->counts());
	}//end testANotificationGoesOutAsSmsToTheNumberOnTheObject()

	public function testAnObjectWithoutANumberSkipsTheSmsAndTheOtherChannelsStillDeliver(): void {
		$dispatcher = $this->dispatcher();
		$firing = $this->firing(['phone' => ''], ['email', 'sms']);

		$this->call($dispatcher, 'emitToRecipient', $firing, $this->delivery(['email', 'sms']));

		$this->assertSame([['alice', 'Your case moved']], $this->mailSent);
		$this->assertSame('', $this->smsSent[0][1], 'the sender is asked and skips an empty number');
		$counts = $firing->tally->counts();
		$this->assertSame(['sent' => 1, 'failed' => 0], $counts['email']);
		$this->assertSame(['sent' => 0, 'failed' => 1], $counts['sms'], 'a skip is not a delivery');
	}//end testAnObjectWithoutANumberSkipsTheSmsAndTheOtherChannelsStillDeliver()

	public function testWithoutAWiredSenderTheSmsIsSkippedNotFailed(): void {
		$dispatcher = $this->dispatcher(withSender: false);

		$outcome = $this->call($dispatcher, 'emitSms', $this->firing(['phone' => '+31612345678']), 'text');

		$this->assertSame(SmsSender::OUTCOME_SKIPPED, $outcome);
		$this->assertSame([], $this->smsSent);
	}//end testWithoutAWiredSenderTheSmsIsSkippedNotFailed()

	public function testANumberThatIsNotAScalarIsTreatedAsNoNumber(): void {
		$dispatcher = $this->dispatcher();

		$outcome = $this->call($dispatcher, 'emitSms', $this->firing(['phone' => ['+31612345678']]), 'text');

		$this->assertSame(SmsSender::OUTCOME_SKIPPED, $outcome);
		$this->assertSame('', $this->smsSent[0][1]);
	}//end testANumberThatIsNotAScalarIsTreatedAsNoNumber()

	public function testAnSmsChannelIsOffForARecipientWithNoStoredChoice(): void {
		$dispatcher = $this->dispatcher();
		$firing = $this->firing(['phone' => '+31612345678'], ['email', 'sms']);
		$delivery = new RecipientDelivery('alice');

		$kept = $this->call($dispatcher, 'applyPreference', $firing, $delivery);

		$this->assertTrue($kept);
		$this->assertSame(['email'], $delivery->channels, 'sms is opt-in, so it is not in the default channels');
	}//end testAnSmsChannelIsOffForARecipientWithNoStoredChoice()

	public function testTheSmsIsSentLastAmongThePersonalChannels(): void {
		$dispatcher = $this->dispatcher();
		$delivery = $this->delivery(['sms', 'activity', 'email', 'nc-notification']);

		$kept = (new ReflectionMethod($dispatcher, 'keptPersonalChannels'))->invoke(null, $delivery);

		$this->assertSame(['nc-notification', 'email', 'activity', 'sms'], $kept);
	}//end testTheSmsIsSentLastAmongThePersonalChannels()
	public function testAResolvedSchemaDefaultDoesNotSwitchTheSmsOn(): void {
		$preferences = $this->createMock(NotificationPreferenceService::class);
		$preferences->method('resolve')->willReturn(['enabled' => true, 'channels' => ['email', 'sms'], 'source' => 'schema-default']);
		$dispatcher = $this->dispatcher(preferences: $preferences);
		$delivery = new RecipientDelivery('alice');

		$this->call($dispatcher, 'applyPreference', $this->firing(['phone' => '+31612345678'], ['email', 'sms']), $delivery);

		$this->assertSame(['email'], $delivery->channels, 'a rule default that names sms is not an opt-in');
	}//end testAResolvedSchemaDefaultDoesNotSwitchTheSmsOn()

	public function testARecipientsOwnChoiceOfSmsKeepsIt(): void {
		$preferences = $this->createMock(NotificationPreferenceService::class);
		$preferences->method('resolve')->willReturn(['enabled' => true, 'channels' => ['email', 'sms'], 'source' => 'user-override']);
		$dispatcher = $this->dispatcher(preferences: $preferences);
		$delivery = new RecipientDelivery('alice');

		$this->call($dispatcher, 'applyPreference', $this->firing(['phone' => '+31612345678'], ['email', 'sms']), $delivery);

		$this->assertSame(['email', 'sms'], $delivery->channels);
	}//end testARecipientsOwnChoiceOfSmsKeepsIt()
}//end class
