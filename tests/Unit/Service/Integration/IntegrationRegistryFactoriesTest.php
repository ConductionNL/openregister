<?php

/**
 * IntegrationRegistryFactories registers the registry, the router, the validators, the leaf registry and every built-in provider.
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

use OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use OCA\OpenRegister\Service\Integration\IntegrationRegistryFactories;
use OCA\OpenRegister\Service\Integration\LeafRegistry;
use OCA\OpenRegister\Service\Integration\PropertyReferenceTypeValidator;
use OCA\OpenRegister\Service\Integration\PropertySemanticReferenceValidator;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationRegistryFactories::class)]
final class IntegrationRegistryFactoriesTest extends TestCase {

	public function testRegisterRegistryRegistersTheCoreServicesThenEveryBuiltinProvider(): void {
		$names   = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name) use (&$names): void {
				$names[] = $name;
			}
		);

		(new IntegrationRegistryFactories())->registerRegistry(context: $context);

		$this->assertSame(
			[
				IntegrationRegistry::class,
				ExternalIntegrationRouter::class,
				PropertyReferenceTypeValidator::class,
				PropertySemanticReferenceValidator::class,
				LeafRegistry::class,
			],
			array_slice($names, 0, 5)
		);
		$this->assertSame(array_keys(BuiltinIntegrationServices::factories()), array_slice($names, 5));
	}//end testRegisterRegistryRegistersTheCoreServicesThenEveryBuiltinProvider()

	public function testTheRegistryFactoryBuildsARegistryFromTheContainer(): void {
		$factories = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('Psr\Log\LoggerInterface')->willReturn($this->createMock(LoggerInterface::class));

		(new IntegrationRegistryFactories())->registerRegistry(context: $context);

		$this->assertInstanceOf(IntegrationRegistry::class, ($factories[IntegrationRegistry::class])($container));
	}//end testTheRegistryFactoryBuildsARegistryFromTheContainer()
}//end class
