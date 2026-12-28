<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Tables listener is wired only when the Tables app ships its event: with
 * Tables installed a deleted table retires its managed schema, without it
 * boot registers nothing for it and never fatals.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Registrar;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Listener\Registrar\FlowsListenerRegistrar;
use OCA\OpenRegister\Listener\TablesTableDeletedListener;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\Registrar\FlowsListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\ContextChat\ContextChatRegistrar::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\Registrar\IntegrationsListenerRegistrar::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\Registrar\IntegrationsWebhookListeners::class)]
class FlowsListenerRegistrarTablesTest extends TestCase
{
    private const TABLE_DELETED = 'OCA\\Tables\\Event\\TableDeletedEvent';

    protected function tearDown(): void
    {
        FunctionShadow::reset();
        parent::tearDown();
    }

    /**
     * The event => listener pairs the registrar wires, with Tables present or not.
     *
     * @return list<string>
     */
    private function wired(bool $tablesInstalled): array
    {
        FunctionShadow::override(
            'class_exists',
            static fn (array $args, callable $real): bool => $args[0] === self::TABLE_DELETED ? $tablesInstalled : $real(...$args)
        );

        $wired   = [];
        $context = $this->createMock(IRegistrationContext::class);
        $context->method('registerEventListener')->willReturnCallback(
            static function (string $event, string $listener) use (&$wired): void {
                $wired[] = $event.' -> '.$listener;
            }
        );

        FlowsListenerRegistrar::register($context);

        return $wired;
    }

    public function testWithTablesInstalledADeletedTableRetiresItsSchema(): void
    {
        $wired = $this->wired(tablesInstalled: true);

        $this->assertContains(self::TABLE_DELETED.' -> '.TablesTableDeletedListener::class, $wired);
        $this->assertSame(1, count(array_keys($wired, self::TABLE_DELETED.' -> '.TablesTableDeletedListener::class, true)));
    }

    public function testWithoutTablesTheListenerIsWiredByNameWithoutLoadingTheEvent(): void
    {
        $asked = 0;
        FunctionShadow::override(
            'class_exists',
            static function (array $args, callable $real) use (&$asked): bool {
                if ($args[0] === self::TABLE_DELETED) {
                    $asked++;
                    return false;
                }

                return $real(...$args);
            }
        );

        $wired   = [];
        $context = $this->createMock(IRegistrationContext::class);
        $context->method('registerEventListener')->willReturnCallback(
            static function (string $event, string $listener) use (&$wired): void {
                $wired[] = $event.' -> '.$listener;
            }
        );

        FlowsListenerRegistrar::register($context);

        // Without Tables the event is never dispatched, so the listener never runs.
        $this->assertSame(0, $asked, 'registration does not look up the Tables event class');
        $this->assertContains(self::TABLE_DELETED.' -> '.TablesTableDeletedListener::class, $wired);
    }
}
