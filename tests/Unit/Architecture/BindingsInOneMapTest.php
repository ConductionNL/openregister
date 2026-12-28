<?php

/**
 * Each contract is bound in exactly one area map.
 *
 * The container keeps the last alias registered for a contract, so a contract
 * bound in two maps resolves by registration order, silently. When a binding
 * moves from ContractBindings to the map of the area whose work its
 * implementation does, this test fails if the old entry was left behind.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\AppHost\AppHostWiring;
use OCA\OpenRegister\BulkAction\BulkActionWiring;
use OCA\OpenRegister\ContextChat\ContextChatRegistrar;
use OCA\OpenRegister\Db\ComplianceMapperBindings;
use OCA\OpenRegister\Db\ConfigurationMapperBindings;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\FilesMapperBindings;
use OCA\OpenRegister\Db\IntegrationsMapperBindings;
use OCA\OpenRegister\Db\PlatformMapperBindings;
use OCA\OpenRegister\Db\ProcessesMapperBindings;
use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Listener\ListenerBootstrap;
use OCA\OpenRegister\Listener\ListenerRegistrar;
use OCA\OpenRegister\Listener\PlatformListenerBindings;
use OCA\OpenRegister\Mcp\McpWiring;
use OCA\OpenRegister\Notifications\NotificationsWiring;
use OCA\OpenRegister\Search\SearchWiring;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\FilesServiceBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\NotificationsServiceBindings;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceWiring;
use OCA\OpenRegister\Service\PlatformServiceBindings;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
final class BindingsInOneMapTest extends TestCase {

	/**
	 * Every map of contract => implementation an area registrar aliases.
	 *
	 * @var list<class-string>
	 */
	private const MAPS = [
		ContractBindings::class,
		IntegrationWiring::class,
		CoreServiceBindings::class,
		ProcessesServiceBindings::class,
		ComplianceServiceBindings::class,
		NotificationsServiceBindings::class,
		PlatformServiceBindings::class,
		NotificationsWiring::class,
		SearchWiring::class,
		FilesRegistrar::class,
		FilesServiceBindings::class,
		McpWiring::class,
		FlowWiring::class,
		ObjectSourceWiring::class,
		AppHostWiring::class,
		BulkActionWiring::class,
		ContextChatRegistrar::class,
		DbRegistrar::class,
		IntegrationsMapperBindings::class,
		ProcessesMapperBindings::class,
		FilesMapperBindings::class,
		PlatformMapperBindings::class,
		ComplianceMapperBindings::class,
		ConfigurationMapperBindings::class,
		ListenerBootstrap::class,
		ListenerRegistrar::class,
		PlatformListenerBindings::class,
	];

	/**
	 * No contract is a key of two maps.
	 *
	 * @return void
	 */
	public function testNoContractIsBoundInTwoMaps(): void {
		$owner = [];
		$twice = [];
		foreach (self::MAPS as $map) {
			foreach (array_keys(\OCA\OpenRegister\Tests\Unit\BindingMapOf::of($map)) as $contract) {
				if (isset($owner[$contract]) === true) {
					$twice[] = $contract . ' in ' . $owner[$contract] . ' and ' . $map;
					continue;
				}

				$owner[$contract] = $map;
			}
		}

		$this->assertSame([], $twice);
		$this->assertArrayHasKey(\OCA\OpenRegister\Service\EmailLinkServiceInterface::class, $owner);
	}//end testNoContractIsBoundInTwoMaps()

	/**
	 * Every service Integrations binds implements the contract it is bound to.
	 *
	 * @return void
	 */
	public function testEveryIntegrationsServiceImplementsItsContract(): void {
		foreach (IntegrationWiring::bindings() as $contract => $service) {
			$this->assertTrue(is_a($service, $contract, true), $service . ' implements ' . $contract);
		}
	}//end testEveryIntegrationsServiceImplementsItsContract()

	/**
	 * The audit entry writer port is bound by Compliance, next to the writer's other two ports.
	 *
	 * @return void
	 */
	public function testTheAuditEntryWriterIsBoundByCompliance(): void {
		$contract = \OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface::class;
		$this->assertSame(\OCA\OpenRegister\Service\Audit\AuditEntryWriter::class, ComplianceServiceBindings::BINDINGS[$contract]);
		$this->assertArrayNotHasKey($contract, ContractBindings::bindings());
	}//end testTheAuditEntryWriterIsBoundByCompliance()

	/**
	 * The link services are bound by Integrations, the area whose work they do.
	 *
	 * @return void
	 */
	public function testTheLinkServicesAreBoundByIntegrations(): void {
		$moved = [
			\OCA\OpenRegister\Service\ContactServiceInterface::class   => \OCA\OpenRegister\Service\ContactService::class,
			\OCA\OpenRegister\Service\DeckCardServiceInterface::class  => \OCA\OpenRegister\Service\DeckCardService::class,
			\OCA\OpenRegister\Service\EmailLinkServiceInterface::class => \OCA\OpenRegister\Service\EmailLinkService::class,
			\OCA\OpenRegister\Service\XwikiLinkServiceInterface::class => \OCA\OpenRegister\Service\XwikiLinkService::class,
		];
		foreach ($moved as $contract => $service) {
			$this->assertSame($service, IntegrationWiring::bindings()[$contract]);
			$this->assertArrayNotHasKey($contract, ContractBindings::bindings());
		}
	}//end testTheLinkServicesAreBoundByIntegrations()

	/**
	 * The credential services are bound by Integrations, the area whose work they do.
	 *
	 * @return void
	 */
	public function testTheCredentialServicesAreBoundByIntegrations(): void {
		$moved = [
			\OCA\OpenRegister\Service\Credential\DoriathCredentialKeys::class              => \OCA\OpenRegister\Service\Credential\DoriathCredentialStore::class,
			\OCA\OpenRegister\Service\Credential\OAuth2CredentialSweepInterface::class     => \OCA\OpenRegister\Service\Credential\OAuth2RefreshService::class,
			\OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface::class => \OCA\OpenRegister\Service\Credential\CredentialAppTokenService::class,
			\OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface::class         => \OCA\OpenRegister\Service\Credential\ProviderCatalogue::class,
		];
		foreach ($moved as $contract => $service) {
			$this->assertSame($service, IntegrationWiring::bindings()[$contract]);
			$this->assertArrayNotHasKey($contract, ContractBindings::bindings());
		}
	}//end testTheCredentialServicesAreBoundByIntegrations()

	/**
	 * The other services whose implementation is integration work are bound by Integrations.
	 *
	 * @return void
	 */
	public function testTheOtherIntegrationServicesAreBoundByIntegrations(): void {
		$moved = [
			\OCA\OpenRegister\Service\AuthenticationTokenFetcherInterface::class            => \OCA\OpenRegister\Service\AuthenticationService::class,
			\OCA\OpenRegister\Kernel\Contracts\ObjectCalendarEventsInterface::class          => \OCA\OpenRegister\Service\CalendarEventService::class,
			\OCA\OpenRegister\Service\Handoff\HandoffServiceInterface::class                 => \OCA\OpenRegister\Service\Handoff\HandoffService::class,
			\OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface::class  => \OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter::class,
			\OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface::class               => \OCA\OpenRegister\Service\Sync\SourceFetcherRegistry::class,
		];
		foreach ($moved as $contract => $service) {
			$this->assertSame($service, IntegrationWiring::bindings()[$contract]);
			$this->assertArrayNotHasKey($contract, ContractBindings::bindings());
		}
	}//end testTheOtherIntegrationServicesAreBoundByIntegrations()

	/**
	 * The deep-link and relation-cleanup bindings are bound by Integrations, which owns their services.
	 *
	 * Their contracts count to Kernel (scripts/component-map.csv), so IntegrationWiring may name
	 * them, and ContractBindings (Configuration) no longer names the Integrations services.
	 *
	 * @return void
	 */
	public function testTheDeepLinkAndCleanupBindingsAreBoundByIntegrations(): void {
		$moved = [
			\OCA\OpenRegister\Service\DeepLinkRegistryServiceInterface::class      => \OCA\OpenRegister\Service\DeepLinkRegistryService::class,
			\OCA\OpenRegister\Service\DeepLinkResolverInterface::class             => \OCA\OpenRegister\Service\DeepLinkRegistryService::class,
			\OCA\OpenRegister\Service\ObjectRelationCleanupServiceInterface::class => \OCA\OpenRegister\Service\ObjectRelationCleanupService::class,
		];
		foreach ($moved as $contract => $service) {
			$this->assertSame($service, IntegrationWiring::bindings()[$contract]);
			$this->assertArrayNotHasKey($contract, ContractBindings::bindings());
		}
	}//end testTheDeepLinkAndCleanupBindingsAreBoundByIntegrations()
}//end class
