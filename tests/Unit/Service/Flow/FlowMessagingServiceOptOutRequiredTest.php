<?php

/**
 * FlowMessagingService is never built without an opt-out authority.
 *
 * The container always resolves the bound OptOutAuthorityInterface into
 * FlowMessagingOverrides. A service built by hand without one could not ask
 * integriq whether an external address may be mailed, so it is refused at
 * construction instead of building an authority of its own.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Notifications\Service\Notification\MessageChannels;
use OCA\OpenRegister\Notifications\Service\Notification\MessageChannelSettings;
use OCA\OpenRegister\Notifications\Service\Notification\MessageAudience;
use LogicException;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSenderInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NcNotificationSenderInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicyInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceServiceInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolverInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplatingInterface;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutAuthorityInterface;
use OCA\OpenRegister\Notifications\Service\Notification\RateLimiterInterface;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSenderInterface;
use OCA\OpenRegister\Service\Flow\FlowMessagingChannels;
use OCA\OpenRegister\Service\Flow\FlowMessagingOverrides;
use OCA\OpenRegister\Service\Flow\FlowMessagingPlatform;
use OCA\OpenRegister\Service\Flow\FlowMessagingRecipients;
use OCA\OpenRegister\Service\Flow\FlowMessagingService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowMessagingService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowEmailAnnouncer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowMessagingChannels::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowMessagingOverrides::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowMessagingPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowMessagingRecipients::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRecipientAddresses::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\MessageAudience::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\MessageChannels::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\GroupRecipients::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\WatcherRecipients::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowActingUser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRecipientBound::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRecipientEntries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowSendGate::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowSendRecipients::class)]
final class FlowMessagingServiceOptOutRequiredTest extends TestCase {

	/**
	 * Without an authority the service is refused.
	 *
	 * @return void
	 */
	public function testAServiceWithoutAnOptOutAuthorityIsRefused(): void {
		$this->expectException(LogicException::class);
		$this->service(overrides: new FlowMessagingOverrides());
	}//end testAServiceWithoutAnOptOutAuthorityIsRefused()

	/**
	 * With one it is built.
	 *
	 * @return void
	 */
	public function testAServiceWithAnOptOutAuthorityIsBuilt(): void {
		$service = $this->service(overrides: new FlowMessagingOverrides(optOut: $this->createMock(OptOutAuthorityInterface::class)));

		$this->assertInstanceOf(FlowMessagingService::class, $service);
	}//end testAServiceWithAnOptOutAuthorityIsBuilt()

	/**
	 * The service over doubles, with the given overrides.
	 *
	 * @param FlowMessagingOverrides $overrides The overrides.
	 *
	 * @return FlowMessagingService
	 */
	private function service(FlowMessagingOverrides $overrides): FlowMessagingService {
		return new FlowMessagingService(
			new FlowMessagingChannels(
				messages: new MessageChannels(
					emailSender: $this->createMock(EmailSenderInterface::class),
					inAppSender: $this->createMock(NcNotificationSenderInterface::class),
					talkSender: $this->createMock(TalkSenderInterface::class),
					settings: new MessageChannelSettings(channelPolicy: $this->createMock(NotificationChannelPolicyInterface::class), templating: $this->createMock(NotificationTemplatingInterface::class))
				)
			),
			new FlowMessagingRecipients(
				audience: new MessageAudience(
					recipients: $this->createMock(NotificationRecipientResolverInterface::class),
					preferences: $this->createMock(NotificationPreferenceServiceInterface::class),
					rateLimiter: $this->createMock(RateLimiterInterface::class)
				),
				userManager: $this->createMock(IUserManager::class)
			),
			new FlowMessagingPlatform(
				appConfig: $this->createMock(IAppConfig::class),
				logger: $this->createMock(LoggerInterface::class),
				eventDispatcher: $this->createMock(IEventDispatcher::class)
			),
			$overrides
		);
	}//end service()
}//end class
