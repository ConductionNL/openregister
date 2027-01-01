<?php

/**
 * IntegrationListenerWiring registers the webhook, harvest, owned-webhook and link listeners.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Contract\EmailLinkReaderInterface;
use OCA\OpenRegister\Event\ObjectWriteRequestEvent;
use OCA\OpenRegister\Listener\MailMessageLinksListener;
use OCA\OpenRegister\Listener\OwnedWebhooksEndWithOwnerListener;
use OCA\OpenRegister\Listener\SourceFetcherRegistrationListener;
use OCA\OpenRegister\Listener\WebhookRequestInterceptionListener;
use OCA\OpenRegister\Service\Integration\IntegrationListenerWiring;
use OCA\OpenRegister\Service\Sync\RegisterSourceFetchersEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\User\Events\BeforeUserDeletedEvent;
use OCP\User\Events\UserChangedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationListenerWiring::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar::class)]
final class IntegrationListenerWiringTest extends TestCase {

	public function testTheIntegrationListenersAreRegisteredFirstAndMailLinksAfterMail(): void {
		$listeners = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener, int $priority = 0) use (&$listeners): void {
				$listeners[] = [$event, $listener, $priority];
			}
		);

		(new IntegrationListenerWiring())->registerListeners(context: $context);

		$this->assertSame(
			[
				[ObjectWriteRequestEvent::class, WebhookRequestInterceptionListener::class, 0],
				[RegisterSourceFetchersEvent::class, SourceFetcherRegistrationListener::class, 0],
				[BeforeUserDeletedEvent::class, OwnedWebhooksEndWithOwnerListener::class, 0],
				[UserChangedEvent::class, OwnedWebhooksEndWithOwnerListener::class, 0],
			],
			array_slice($listeners, 0, 4)
		);
		foreach (MailMessageLinksListener::EVENTS as $event) {
			$this->assertContains([$event, MailMessageLinksListener::class, MailMessageLinksListener::PRIORITY], $listeners);
		}
	}//end testTheIntegrationListenersAreRegisteredFirstAndMailLinksAfterMail()
}//end class
