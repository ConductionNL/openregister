<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The access listeners are wired to exactly their events, and the service
 * bootstrap registers what the service registrar registers: both were reached
 * only through Application::register (cache/or-indirect-only-remaining).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Registrar;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Event\PersonLinkedEvent;
use OCA\OpenRegister\Event\PersonLinkUpdatedEvent;
use OCA\OpenRegister\Event\PersonUnlinkedEvent;
use OCA\OpenRegister\Listener\IdentityClaimsLoginListener;
use OCA\OpenRegister\Listener\ObjectFolderReshareGuard;
use OCA\OpenRegister\Listener\PersonalTokenGrantRevokedListener;
use OCA\OpenRegister\Listener\PlatformShareRoutingListener;
use OCA\OpenRegister\Listener\Registrar\AccessListenerRegistrar;
use OCA\OpenRegister\Listener\ServiceAccountLoginListener;
use OCA\OpenRegister\Listener\SharerViewsEndWithUserListener;
use OCA\OpenRegister\Listener\SlotOccupantAuditListener;
use OCA\OpenRegister\Service\ServiceBootstrap;
use OCA\OpenRegister\Service\ServiceRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Authentication\Events\TokenInvalidatedEvent;
use OCP\Share\Events\BeforeShareCreatedEvent;
use OCP\User\Events\BeforeUserDeletedEvent;
use OCP\User\Events\PostLoginEvent;
use OCP\User\Events\UserLoggedInEvent;
use PHPUnit\Framework\TestCase;

class AccessListenerRegistrarTest extends TestCase
{
    public function testWiresEveryAccessListenerToItsEventsAndNothingElse(): void
    {
        $wired   = [];
        $context = $this->createMock(IRegistrationContext::class);
        $context->method('registerEventListener')->willReturnCallback(
            static function (string $event, string $listener) use (&$wired): void {
                $wired[] = $event.' -> '.$listener;
            }
        );
        $context->expects($this->never())->method('registerService');

        AccessListenerRegistrar::register($context);

        $this->assertSame(
            [
                UserLoggedInEvent::class.' -> '.IdentityClaimsLoginListener::class,
                PostLoginEvent::class.' -> '.ServiceAccountLoginListener::class,
                BeforeUserDeletedEvent::class.' -> '.SharerViewsEndWithUserListener::class,
                TokenInvalidatedEvent::class.' -> '.PersonalTokenGrantRevokedListener::class,
                BeforeShareCreatedEvent::class.' -> '.PlatformShareRoutingListener::class,
                BeforeShareCreatedEvent::class.' -> '.ObjectFolderReshareGuard::class,
                PersonLinkedEvent::class.' -> '.SlotOccupantAuditListener::class,
                PersonLinkUpdatedEvent::class.' -> '.SlotOccupantAuditListener::class,
                PersonUnlinkedEvent::class.' -> '.SlotOccupantAuditListener::class,
            ],
            $wired
        );
    }

    public function testServiceBootstrapRegistersWhatTheServiceRegistrarRegisters(): void
    {
        $viaBootstrap = $this->recordedRegistrations(static fn (IRegistrationContext $context) => ServiceBootstrap::register($context));
        $viaRegistrar = $this->recordedRegistrations(static fn (IRegistrationContext $context) => ServiceRegistrar::register($context));

        $this->assertNotSame([], $viaBootstrap);
        $this->assertSame($viaRegistrar, $viaBootstrap);
    }

    /**
     * Every service id and alias a registration callback asks the context for, in order.
     *
     * @param callable $register The registration to run against a recording context.
     *
     * @return list<string> One line per registration call.
     */
    private function recordedRegistrations(callable $register): array
    {
        $calls   = [];
        $context = $this->createMock(IRegistrationContext::class);
        $context->method('registerService')->willReturnCallback(
            static function (string $name) use (&$calls): void {
                $calls[] = 'service '.$name;
            }
        );
        $context->method('registerServiceAlias')->willReturnCallback(
            static function (string $alias, string $target) use (&$calls): void {
                $calls[] = 'alias '.$alias.' -> '.$target;
            }
        );
        $context->method('registerEventListener')->willReturnCallback(
            static function (string $event, string $listener) use (&$calls): void {
                $calls[] = 'listener '.$event.' -> '.$listener;
            }
        );

        $register($context);

        return $calls;
    }
}
