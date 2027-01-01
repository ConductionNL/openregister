<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for ConnectorRoutedProviderTrait through a host provider. A
 * connector-routed provider sits in the external group, stores externally
 * and names its OpenConnector source; its required app is the installed
 * fleet id (the current name first, then the legacy one), the canonical id
 * when neither is installed; it is enabled only when one of them is
 * installed, a failing app manager counting as not installed; its health is
 * the router's probe of it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorRoutedProviderTrait;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting;
use OCP\App\IAppManager;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ConnectorRoutedProviderTraitDirectTest extends TestCase
{
    /**
     * A host provider over the given installed app ids.
     *
     * @param list<string>|null                       $installed The installed ids; null makes the app manager fail.
     * @param ExternalIntegrationRouterInterface|null $router    The router.
     *
     * @return AbstractIntegrationProvider
     */
    private function host(?array $installed, ?ExternalIntegrationRouterInterface $router = null): AbstractIntegrationProvider
    {
        $apps = $this->createStub(IAppManager::class);
        if ($installed === null) {
            $apps->method('isInstalled')->willThrowException(new RuntimeException('no app manager'));
        } else {
            $apps->method('isInstalled')->willReturnCallback(static fn (string $id): bool => in_array($id, $installed, true));
        }

        $routing = new ConnectorRouting(
            router: ($router ?? $this->createStub(ExternalIntegrationRouterInterface::class)),
            appManager: $apps,
            l10n: $this->createStub(IL10N::class)
        );

        return new class ($routing) extends AbstractIntegrationProvider {
            use ConnectorRoutedProviderTrait;

            public const SOURCE_ID = 'handelsregister';

            private const REQUIRED_APP = 'integriq';

            public function __construct(ConnectorRouting $routing)
            {
                $this->useRouting(routing: $routing);
            }

            public function getId(): string
            {
                return 'handelsregister';
            }

            public function getLabel(): string
            {
                return 'Handelsregister';
            }

            public function getIcon(): string
            {
                return 'Domain';
            }
        };
    }

    public function testAConnectorRoutedProviderIsExternalAndNamesItsSource(): void
    {
        $provider = $this->host([]);

        $this->assertSame('external', $provider->getGroup());
        $this->assertSame('external', $provider->getStorageStrategy());
        $this->assertSame('handelsregister', $provider->getOpenConnectorSource());
    }

    public function testTheRequiredAppIsTheInstalledFleetIdCurrentNameFirst(): void
    {
        $this->assertSame('integriq', $this->host(['integriq', 'openconnector'])->getRequiredApp());
        $this->assertSame('openconnector', $this->host(['openconnector'])->getRequiredApp());
        $this->assertSame('integriq', $this->host([])->getRequiredApp());
    }

    public function testItIsEnabledOnlyWhenTheConnectorAppIsInstalled(): void
    {
        $this->assertTrue($this->host(['integriq'])->isEnabled());
        $this->assertTrue($this->host(['openconnector'])->isEnabled());
        $this->assertFalse($this->host(['opencatalogi'])->isEnabled());
        $this->assertFalse($this->host(null)->isEnabled());
        $this->assertSame('integriq', $this->host(null)->getRequiredApp());
    }

    public function testItsHealthIsTheRoutersProbeOfIt(): void
    {
        $router   = $this->createMock(ExternalIntegrationRouterInterface::class);
        $provider = $this->host(['integriq'], $router);
        $router->expects($this->once())->method('probe')->with($this->identicalTo($provider))->willReturn(['status' => 'ok']);

        $this->assertSame(['status' => 'ok'], $provider->health());
    }
}
