<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the six abstract event bases no test named and the
 * twelve created/deleted (or requested/ended) events built on them: each
 * is a Nextcloud event, hands back exactly the entity or identifiers it
 * was raised with, and every pair is two distinct classes so a listener
 * for one never receives the other.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Event\AbstractApplicationEvent;
use OCA\OpenRegister\Event\AbstractConfigurationEvent;
use OCA\OpenRegister\Event\AbstractOrganisationEvent;
use OCA\OpenRegister\Event\AbstractRegistrySubscriptionEvent;
use OCA\OpenRegister\Event\AbstractSourceEvent;
use OCA\OpenRegister\Event\AbstractViewEvent;
use OCA\OpenRegister\Event\ApplicationCreatedEvent;
use OCA\OpenRegister\Event\ApplicationDeletedEvent;
use OCA\OpenRegister\Event\ConfigurationCreatedEvent;
use OCA\OpenRegister\Event\ConfigurationDeletedEvent;
use OCA\OpenRegister\Event\OrganisationCreatedEvent;
use OCA\OpenRegister\Event\OrganisationDeletedEvent;
use OCA\OpenRegister\Event\RegistrySubscriptionEndedEvent;
use OCA\OpenRegister\Event\RegistrySubscriptionRequestedEvent;
use OCA\OpenRegister\Event\SourceCreatedEvent;
use OCA\OpenRegister\Event\SourceDeletedEvent;
use OCA\OpenRegister\Event\ViewCreatedEvent;
use OCA\OpenRegister\Event\ViewDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\ApplicationInterface;
use OCA\OpenRegister\Kernel\Contracts\ConfigurationInterface;
use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EntityLifecycleEventsTest extends TestCase
{
    /**
     * @return array<string, array{class-string, class-string, class-string, class-string, string}>
     */
    public static function entityEvents(): array
    {
        return [
            'application'   => [ApplicationCreatedEvent::class, ApplicationDeletedEvent::class, AbstractApplicationEvent::class, ApplicationInterface::class, 'getApplication'],
            'configuration' => [ConfigurationCreatedEvent::class, ConfigurationDeletedEvent::class, AbstractConfigurationEvent::class, ConfigurationInterface::class, 'getConfiguration'],
            'organisation'  => [OrganisationCreatedEvent::class, OrganisationDeletedEvent::class, AbstractOrganisationEvent::class, OrganisationInterface::class, 'getOrganisation'],
            'source'        => [SourceCreatedEvent::class, SourceDeletedEvent::class, AbstractSourceEvent::class, SourceInterface::class, 'getSource'],
            'view'          => [ViewCreatedEvent::class, ViewDeletedEvent::class, AbstractViewEvent::class, ViewInterface::class, 'getView'],
        ];
    }

    #[DataProvider('entityEvents')]
    public function testEachEventOfThePairCarriesTheEntityItWasRaisedWith(
        string $created,
        string $deleted,
        string $base,
        string $contract,
        string $getter
    ): void {
        self::assertNotSame($created, $deleted);
        foreach ([$created, $deleted] as $class) {
            $entity = $this->createStub($contract);
            $event  = new $class($entity);
            self::assertInstanceOf(Event::class, $event);
            self::assertInstanceOf($base, $event);
            self::assertSame($entity, $event->$getter());
        }
    }

    public function testRegistrySubscriptionEventsCarryObjectRegistryAndIdentity(): void
    {
        $requested = new RegistrySubscriptionRequestedEvent(
            objectUuid: 'obj-uuid',
            register: 'personen',
            schema: 'persoon',
            registry: 'brp',
            identityValue: '999993653'
        );
        $ended     = new RegistrySubscriptionEndedEvent('obj-uuid', 'brp', '999993653');
        foreach ([$requested, $ended] as $event) {
            self::assertInstanceOf(Event::class, $event);
            self::assertInstanceOf(AbstractRegistrySubscriptionEvent::class, $event);
            self::assertSame('obj-uuid', $event->getObjectUuid());
            self::assertSame('brp', $event->getRegistry());
            self::assertSame('999993653', $event->getIdentityValue());
        }

        self::assertNotInstanceOf(RegistrySubscriptionEndedEvent::class, $requested);
        self::assertSame(
            ['objectUuid' => 'obj-uuid', 'register' => 'personen', 'schema' => 'persoon', 'registry' => 'brp', 'identityValue' => '999993653'],
            $requested->getPayload()
        );
    }
}
