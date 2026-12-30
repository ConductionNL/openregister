<?php

/**
 * The repair step factories a leaf app registers build the generic steps with what the container holds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\LeafRegistration;
use OCA\OpenRegister\AppHost\Repair\GenericInitializeSettings;
use OCA\OpenRegister\AppHost\Service\AppHostSettingsService;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface;
use OCA\OpenRegister\Service\Credential\DoriathApplicationRegistrarInterface;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\AppHost\LeafRegistration::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Repair\GenericInitializeSettings::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Repair\CredentialOnboarding::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class LeafRegistrationRepairStepsTest extends TestCase {

	/**
	 * The InitializeSettings step is the generic one, for the leaf app, with the
	 * container's settings service and the credential onboarding's three services.
	 *
	 * @return void
	 */
	public function testInitializeSettingsIsBuiltWithTheOnboardingServices(): void {
		$services = [
			'OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsService'                  => $this->createMock(AppHostSettingsService::class),
			'Psr\\Log\\LoggerInterface'                                                    => $this->createMock(LoggerInterface::class),
			'OCP\\App\\IAppManager'                                                        => $this->createMock(IAppManager::class),
			'OCA\\OpenRegister\\Service\\Credential\\CredentialAppTokenService'           => $this->createMock(CredentialAppTokenServiceInterface::class),
			'OCA\\OpenRegister\\Service\\Credential\\DoriathApplicationRegistrar'         => $this->createMock(DoriathApplicationRegistrarInterface::class),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		$context = new RecordingRegistrationContext();
		(new LeafRegistration(context: $context, appId: 'petstore'))->registerRepairSteps(repairNs: 'OCA\\PetStoreFixture\\Repair');
		$step = $context->factories['OCA\\PetStoreFixture\\Repair\\InitializeSettings']($container);

		self::assertInstanceOf(expected: GenericInitializeSettings::class, actual: $step);
		self::assertSame(expected: 'petstore', actual: self::prop(object: $step, name: 'appId'));
		self::assertSame(expected: $services['OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsService'], actual: self::prop(object: $step, name: 'settingsService'));
		self::assertSame(expected: $services['OCP\\App\\IAppManager'], actual: self::prop(object: $step, name: 'appManager'));
		self::assertSame(expected: $services['OCA\\OpenRegister\\Service\\Credential\\CredentialAppTokenService'], actual: self::prop(object: $step, name: 'tokenService'));
		self::assertSame(expected: $services['OCA\\OpenRegister\\Service\\Credential\\DoriathApplicationRegistrar'], actual: self::prop(object: $step, name: 'applicationRegistrar'));
	}//end testInitializeSettingsIsBuiltWithTheOnboardingServices()

	/**
	 * A property of the built step.
	 *
	 * @param object $object The step.
	 * @param string $name   The property.
	 *
	 * @return mixed The value.
	 */
	private static function prop(object $object, string $name): mixed {
		return (new \ReflectionProperty($object, $name))->getValue($object);
	}//end prop()
}//end class
