<?php

/**
 * The configuration registrar registers its services in a fixed order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar;
use OCA\OpenRegister\Kernel\Contracts\Search\SearchBackendSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener;
use OCA\OpenRegister\Service\Configuration\ConfigurationServiceFactories;
use OCA\OpenRegister\Service\Configuration\ConfigurationServiceRegistrar;
use OCA\OpenRegister\Service\Settings\SearchBackendHandler;
use OCA\OpenRegister\Tests\Unit\AppHost\FactoryWiringAssertions;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;
use OCP\AppFramework\IAppContainer;

class ConfigurationServiceRegistrarTest extends TestCase {
	use FactoryWiringAssertions;

	/**
	 * Optional dependencies these factories leave out on purpose.
	 *
	 * @var array<string,string>
	 */
	private const LEFT_OUT = [
		'OCA\OpenRegister\Service\Settings\ValidationOperationsHandler::$validateHandler' => 'Resolved on first use through the container the factory passes'
			. ' (getValidateHandler()): building ValidateObject here would be a construction cycle.',
	];

	/**
	 * Optional dependencies stored under another property name.
	 *
	 * @var array<string,string>
	 */
	private const HELD_BY = [];

	/**
	 * register() registers the configuration, settings and deployment services, in this order.
	 *
	 * A later registration of the same name replaces an earlier one, so the
	 * order is part of what the container hands out.
	 *
	 * @return void
	 */
	public function testRegistersTheServicesInOrder(): void {
		$context = new RecordingRegistrationContext();
		ConfigurationServiceRegistrar::register(context: $context);

		$this->assertSame(
			[
				'OCA\OpenRegister\Service\Configuration\UploadHandler',
				'OCA\OpenRegister\Service\Configuration\GitHubHandler',
				'OCA\OpenRegister\Service\Configuration\ImportHandler',
				'OCA\OpenRegister\Service\Configuration\ImportHandler',
				'OCA\OpenRegister\Service\Configuration\ExportHandler',
				'OCA\OpenRegister\Service\ConfigurationService',
				'OCA\OpenRegister\Service\Translation\TranslationProviderInterface',
				'OCA\OpenRegister\Service\Settings\ValidationOperationsHandler',
				'OCA\OpenRegister\Service\SettingsService',
				'OCA\OpenRegister\Service\TenantKeyService',
				'OCA\OpenRegister\Service\ShippedBaseline\ShippedBaselineStore',
				'OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision',
				'OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuard',
				'OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationValueStore',
				'OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftService',
				'OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentPreviewService',
				'OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentService',
				'OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationExplainer',
				'OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationBundleService',
				'OCA\OpenRegister\Service\ConfigurationDeployment\SettingsDraftGate',
				'OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSeedService',
			],
			$context->services
		);
	}//end testRegistersTheServicesInOrder()

	/**
	 * Every factory builds an instance of the name it is registered under.
	 *
	 * The container hands each factory a test double for every service it asks for.
	 * Each built service, and each parameter object it holds, must also hold
	 * every nullable object dependency its constructor declares.
	 *
	 * @return void
	 */
	public function testEveryFactoryBuildsItsService(): void {
		$context = new RecordingRegistrationContext();
		ConfigurationServiceRegistrar::register(context: $context);

		$doubles   = [];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$doubles) {
				$doubles[$id] ??= $this->createMock($id);
				return $doubles[$id];
			}
		);

		foreach ($context->factories as $name => $factory) {
			$service = $factory($container);
			$this->assertInstanceOf($name, $service, $name);
			$this->assertFactorySuppliedEveryOptionalDependency(service: $service, allowList: self::LEFT_OUT, properties: self::HELD_BY);
		}
	}//end testEveryFactoryBuildsItsService()

	/**
	 * The registrar subscribes Configuration's own listeners: its schema declaration check, then ConfigurationListenerRegistrar's.
	 * Search's settings port resolves to the search backend handler, which implements it; it is the only alias.
	 *
	 * @return void
	 */
	public function testTheSearchBackendSettingsAreAnsweredByTheHandler(): void {
		$context = new RecordingRegistrationContext();
		ConfigurationServiceRegistrar::register(context: $context);

		$this->assertSame(
			[['alias' => SearchBackendSettingsInterface::class, 'target' => SearchBackendHandler::class]],
			$context->aliases
		);
		$this->assertInstanceOf(SearchBackendSettingsInterface::class, new SearchBackendHandler());
	}//end testTheSearchBackendSettingsAreAnsweredByTheHandler()

	/**
	 * The only listener the registrar registers is Configuration's own schema declaration check.
	 *
	 * Every other listener stays with ListenerRegistrar.
	 *
	 * @return void
	 */
	public function testRegistersOnlyTheConfigurationListeners(): void {
		$context = new RecordingRegistrationContext();
		ConfigurationServiceRegistrar::register(context: $context);

		$own = new RecordingRegistrationContext();
		ConfigurationListenerRegistrar::register(context: $own);

		$this->assertSame(
			[
				['event' => SchemaDeclarationChecksInterface::class, 'listener' => ReferenceCardDeclarationCheckListener::class],
				[
					'event' => 'OCA\OpenRegister\Service\Config\RegisterShareableConfigTypesEvent',
					'listener' => 'OCA\OpenRegister\Listener\ShareableConfigTypeRegistrationListener',
				],
			],
			$context->listeners
		);
		$this->assertSame($own->listeners, array_slice($context->listeners, 1));
	}//end testRegistersOnlyTheConfigurationListeners()

	/**
	 * register() registers exactly the factory list, in its order.
	 *
	 * The ImportHandler's two registrations share one factory, as before the
	 * factories moved out of the registrar.
	 *
	 * @return void
	 */
	public function testRegistersTheFactoryListUnchanged(): void {
		$context = new RecordingRegistrationContext();
		ConfigurationServiceRegistrar::register(context: $context);

		$factories = ConfigurationServiceFactories::all();

		$this->assertSame(expected: array_column(array: $factories, column_key: 0), actual: $context->services);
		$this->assertCount(expectedCount: 21, haystack: $factories);
		$this->assertSame(expected: $factories[2][1], actual: $factories[3][1]);
	}//end testRegistersTheFactoryListUnchanged()
}//end class
