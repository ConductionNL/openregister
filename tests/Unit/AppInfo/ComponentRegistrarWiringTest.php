<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

use OCA\OpenRegister\AppInfo\Application;
use OCA\OpenRegister\Db\PlatformMapperRegistrar;
use OCA\OpenRegister\Db\ConfigurationMapperRegistrar;
use OCA\OpenRegister\Db\ComplianceMapperRegistrar;
use OCA\OpenRegister\Db\FilesMapperRegistrar;
use OCA\OpenRegister\Db\IntegrationsMapperRegistrar;
use OCA\OpenRegister\Db\ProcessesMapperRegistrar;
use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Mcp\McpRegistrar;
use OCA\OpenRegister\Notifications\NotificationsRegistrar;
use OCA\OpenRegister\Search\SearchRegistrar;
use OCA\OpenRegister\Service\NotificationsServiceRegistrar;
use OCA\OpenRegister\Service\PlatformServiceRegistrar;
use OCA\OpenRegister\Service\ComplianceServiceRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Application::register reaches every component registrar, so a component's interfaces resolve.
 */
#[CoversClass(\OCA\OpenRegister\AppInfo\Application::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\AppHostRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\AppHostWiring::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\FeatureToggleRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\FeatureToggleWiring::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\ObservabilityRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\ObservabilityWiring::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\BulkAction\BulkActionRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\BulkAction\BulkActionWiring::class)]
#[UsesClass(\OCA\OpenRegister\Capabilities\CapabilityRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\ContextChat\ContextChatRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersWiring::class)]
#[UsesClass(\OCA\OpenRegister\Db\DbRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MapperRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MapperWiring::class)]
#[UsesClass(\OCA\OpenRegister\Db\PlatformMapperBindings::class)]
#[UsesClass(\OCA\OpenRegister\Db\PlatformMapperRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationMapperBindings::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationMapperRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\ComplianceMapperBindings::class)]
#[UsesClass(\OCA\OpenRegister\Db\ComplianceMapperRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\FilesMapperBindings::class)]
#[UsesClass(\OCA\OpenRegister\Db\FilesMapperRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\IntegrationsMapperBindings::class)]
#[UsesClass(\OCA\OpenRegister\Db\IntegrationsMapperRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessesMapperBindings::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessesMapperRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Files\FilesRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ListenerBootstrap::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\AccessListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\FlowsListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\WorkListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\Registrar\McpListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\McpProviderDiscovery::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\McpRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\McpWiring::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\MiddlewareRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\MiddlewareWiring::class)]
#[UsesClass(\OCA\OpenRegister\Notification\NotifierRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerWiring::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\NotificationsRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\NotificationsWiring::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchProviderRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationServiceRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\ContractBindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ContractBindingsRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\GdprRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationListenerWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationServiceWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationSeamWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationFlowLinkWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationOutboundWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationBootWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\ObjectSourceWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\NotificationsServiceBindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\NotificationsServiceRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\PlatformServiceBindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\PlatformServiceRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\ComplianceServiceRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\ComplianceServiceBindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacHierarchyWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\ServiceBootstrap::class)]
#[UsesClass(\OCA\OpenRegister\Service\ServiceRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Bootstrap::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\LeafAdoption::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\LeafRegistration::class)]
#[UsesClass(\OCA\OpenRegister\Listener\CoreListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\ComplianceListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\Registrar\SearchListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\ProcessesServiceRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\RegisteredRelease::class)]
#[UsesClass(\OCA\OpenRegister\Service\FilesServiceBindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeferredFileAccessRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\ServiceAliases::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
class ComponentRegistrarWiringTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function components(): array
    {
        return [
            'files'         => [FilesRegistrar::BINDINGS],
            'mcp'           => [McpRegistrar::BINDINGS],
            'notifications' => [NotificationsRegistrar::BINDINGS],
            'notifications services' => [NotificationsServiceRegistrar::BINDINGS],
            'platform mappers' => [PlatformMapperRegistrar::BINDINGS],
            'platform services' => [PlatformServiceRegistrar::BINDINGS],
            'compliance services' => [ComplianceServiceRegistrar::BINDINGS],
            'configuration mappers' => [ConfigurationMapperRegistrar::BINDINGS],
            'compliance mappers' => [ComplianceMapperRegistrar::BINDINGS],
            'files mappers' => [FilesMapperRegistrar::BINDINGS],
            'integrations mappers' => [IntegrationsMapperRegistrar::BINDINGS],
            'processes mappers' => [ProcessesMapperRegistrar::BINDINGS],
            'search'        => [SearchRegistrar::BINDINGS],
        ];
    }//end components()

    /**
     * @param array<string, string> $bindings The component's interface to class bindings.
     */
    #[DataProvider('components')]
    public function testApplicationBindsTheComponentsInterfaces(array $bindings): void
    {
        $context = new RecordingRegistrationContext();
        (new ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($context);

        $this->assertNotSame([], $bindings);
        foreach ($bindings as $contract => $service) {
            $this->assertContains(['alias' => $contract, 'target' => $service], $context->aliases);
        }
    }//end testApplicationBindsTheComponentsInterfaces()

    /**
     * Application::register still registers the objects search provider exactly once,
     * now through SearchRegistrar, beside the providers Notifications and Processes register.
     */
    public function testApplicationRegistersTheObjectsSearchProviderOnce(): void
    {
        $context = new RecordingRegistrationContext();
        (new ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($context);

        $counts = array_count_values($context->searchProviders);
        $this->assertSame(1, $counts['OCA\OpenRegister\Search\ObjectsProvider'] ?? 0);
        $this->assertSame(1, $counts['OCA\OpenRegister\Search\FlowTasksProvider'] ?? 0);
        $this->assertSame(1, $counts['OCA\OpenRegister\Notifications\Search\TimelineEntriesProvider'] ?? 0);
    }//end testApplicationRegistersTheObjectsSearchProviderOnce()
}//end class
