<?php

/**
 * The access-and-status role IntegrationProvider extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\IntegrationAccessStatus;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\Integration\Providers\BookmarksProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The split keeps the whole provider contract: the role is extended, every provider still implements it, no method is lost.
 */
final class IntegrationAccessStatusRoleTest extends TestCase {

	public function testTheProviderContractExtendsTheRole(): void {
		$this->assertContains(IntegrationAccessStatus::class, class_implements(IntegrationProvider::class));
		$this->assertContains(IntegrationAccessStatus::class, class_implements(BookmarksProvider::class));
	}

	public function testTheRoleDeclaresOnlyThePermissionCredentialAndHealthDescriptors(): void {
		$names = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(IntegrationAccessStatus::class))->getMethods()
		);
		sort($names);

		$this->assertSame(['authRequirements', 'health', 'requiresPermission'], $names);
	}

	public function testTheProviderContractStillOffersElevenMethodsAndDeclaresEightItself(): void {
		$port  = new ReflectionClass(IntegrationProvider::class);
		$own   = array_filter(
			$port->getMethods(),
			static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === IntegrationProvider::class
		);
		$names = array_map(static fn (ReflectionMethod $method): string => $method->getName(), $port->getMethods());

		$this->assertCount(11, $names);
		$this->assertCount(8, $own);
		foreach (['authRequirements', 'health', 'requiresPermission'] as $method) {
			$this->assertContains($method, $names);
		}
	}

	public function testAProviderWrittenAgainstTheWholeContractStillSatisfiesIt(): void {
		$provider = new class implements IntegrationProvider {
			public function getId(): string { return 'demo'; }
			public function getLabel(): string { return 'Demo'; }
			public function getIcon(): string { return 'icon-demo'; }
			public function getGroup(): ?string { return null; }
			public function getRequiredApp(): ?string { return null; }
			public function getStorageStrategy(): string { return 'external'; }
			public function getOpenConnectorSource(): ?string { return null; }
			public function isEnabled(): bool { return true; }
			public function requiresPermission(): ?string { return 'demo.read'; }
			public function authRequirements(): array { return ['type' => 'none']; }
			public function health(): array { return ['status' => 'ok']; }
		};

		$this->assertInstanceOf(IntegrationAccessStatus::class, $provider);
		$this->assertSame('demo.read', $provider->requiresPermission());
		$this->assertSame(['status' => 'ok'], $provider->health());
	}
}
