<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct call of NotificationsListenerWiring::register, which no test called
 * by name: the six system-entity create/update events (configuration, source,
 * agent) each reach SystemEntityNotificationListener, and nothing else is wired.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Listener\Registrar;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Event\AgentCreatedEvent;
use OCA\OpenRegister\Event\AgentUpdatedEvent;
use OCA\OpenRegister\Event\ConfigurationCreatedEvent;
use OCA\OpenRegister\Event\ConfigurationUpdatedEvent;
use OCA\OpenRegister\Event\SourceCreatedEvent;
use OCA\OpenRegister\Event\SourceUpdatedEvent;
use OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerWiring;
use OCA\OpenRegister\Notifications\Listener\SystemEntityNotificationListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

class NotificationsListenerWiringTest extends TestCase
{
    public function testEverySystemEntityEventReachesTheNotificationListener(): void
    {
        $wired   = [];
        $context = $this->createMock(IRegistrationContext::class);
        $context->expects($this->exactly(6))
            ->method('registerEventListener')
            ->willReturnCallback(
                function (string $event, string $listener) use (&$wired): void {
                    $wired[$event] = $listener;
                }
            );

        NotificationsListenerWiring::register($context);

        $this->assertSame(
            [
                ConfigurationCreatedEvent::class => SystemEntityNotificationListener::class,
                ConfigurationUpdatedEvent::class => SystemEntityNotificationListener::class,
                SourceCreatedEvent::class        => SystemEntityNotificationListener::class,
                SourceUpdatedEvent::class        => SystemEntityNotificationListener::class,
                AgentCreatedEvent::class         => SystemEntityNotificationListener::class,
                AgentUpdatedEvent::class         => SystemEntityNotificationListener::class,
            ],
            $wired
        );
    }
}
