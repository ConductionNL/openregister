<?php

/**
 * The integration controllers are registered with factories that build them
 * from the container, each collaborator fetched under its own id.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\IntegrationControllersWiring;
use OCA\OpenRegister\Controller\IntegrationsController;
use OCA\OpenRegister\Controller\ObjectIntegrationsController;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for IntegrationControllersWiring.
 */
#[CoversClass(\OCA\OpenRegister\Controller\IntegrationControllersWiring::class)]
#[UsesClass(\OCA\OpenRegister\Controller\IntegrationsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\ObjectIntegrationsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\IntegrationsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectIntegrationsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectIntegrationsDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectIntegrationsAccess::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RelationsObjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class IntegrationControllersWiringTest extends TestCase {

	/**
	 * The services each id resolves to.
	 *
	 * @return array<string, class-string> The interface to mock per id.
	 */
	private static function served(): array {
		return [
			'OCP\IRequest' => IRequest::class,
			'OCP\IUserSession' => IUserSession::class,
			'OCP\IGroupManager' => IGroupManager::class,
			'Psr\Log\LoggerInterface' => LoggerInterface::class,
			IntegrationCatalogueInterface::class => IntegrationCatalogueInterface::class,
			ObjectOperationsInterface::class => ObjectOperationsInterface::class,
			SchemaMapperInterface::class => SchemaMapperInterface::class,
			ObjectTimelineInterface::class => ObjectTimelineInterface::class,
			ObjectAccessInterface::class => ObjectAccessInterface::class,
			IntegrationCreateIdempotency::class => IntegrationCreateIdempotency::class,
		];
	}//end served()

	/**
	 * Register the wiring and return the factories by service name.
	 *
	 * @return array<string, callable> The factories.
	 */
	private function factories(): array {
		$factories = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		IntegrationControllersWiring::register(context: $context);

		return $factories;
	}//end factories()

	/**
	 * A container serving a mock per known id, recording what was asked.
	 *
	 * @param list<string> $asked Receives each id asked.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(array &$asked): ContainerInterface {
		$mocks = [];
		foreach (self::served() as $id => $interface) {
			$mocks[$id] = $this->createMock($interface);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($mocks, &$asked): object {
				$asked[] = $id;
				return $mocks[$id];
			}
		);

		return $container;
	}//end container()

	public function testBothControllersAreRegistered(): void {
		$this->assertSame(
			[IntegrationsController::class, ObjectIntegrationsController::class],
			array_keys($this->factories())
		);
	}//end testBothControllersAreRegistered()

	public function testTheIntegrationsControllerIsBuiltFromTheContainer(): void {
		$asked      = [];
		$controller = $this->factories()[IntegrationsController::class]($this->container(asked: $asked));

		$this->assertInstanceOf(IntegrationsController::class, $controller);
		$this->assertSame(
			['OCP\IRequest', IntegrationCatalogueInterface::class, 'OCP\IUserSession', 'OCP\IGroupManager', 'Psr\Log\LoggerInterface'],
			$asked
		);
	}//end testTheIntegrationsControllerIsBuiltFromTheContainer()

	public function testTheObjectIntegrationsControllerIsBuiltFromTheContainer(): void {
		$asked      = [];
		$controller = $this->factories()[ObjectIntegrationsController::class]($this->container(asked: $asked));

		$this->assertInstanceOf(ObjectIntegrationsController::class, $controller);
		$this->assertSame(
			[
				'OCP\IRequest',
				IntegrationCatalogueInterface::class,
				ObjectOperationsInterface::class,
				SchemaMapperInterface::class,
				ObjectTimelineInterface::class,
				ObjectAccessInterface::class,
				'Psr\Log\LoggerInterface',
				IntegrationCreateIdempotency::class,
			],
			$asked
		);
	}//end testTheObjectIntegrationsControllerIsBuiltFromTheContainer()
}//end class
