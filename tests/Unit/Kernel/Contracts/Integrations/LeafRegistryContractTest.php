<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The leaf catalogue is an Integrations contract: the capabilities and the
 * render-mode parity check name it in lib/Kernel/Contracts/Integrations,
 * LeafRegistry implements it, the integration wiring binds it, and the former
 * name still resolves to the same interface.
 *
 * @spec openspec/changes/app-leaf-provider-registration/specs/leaf-provider-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafRegistryInterface;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\Integration\LeafRegistry;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
final class LeafRegistryContractTest extends TestCase {
	public function testTheContractLivesInTheIntegrationsContractsNamespace(): void {
		$contract = new ReflectionClass(LeafRegistryInterface::class);

		$this->assertTrue($contract->isInterface());
		$this->assertSame('OCA\OpenRegister\Kernel\Contracts\Integrations', $contract->getNamespaceName());
		$this->assertSame(['getDescriptors', 'describeForCapabilities'], get_class_methods(LeafRegistryInterface::class));
	}

	public function testTheRegistryImplementsItAndTheIntegrationWiringBindsIt(): void {
		$this->assertTrue(is_a(LeafRegistry::class, LeafRegistryInterface::class, true));

		$bindings = json_decode((string) file_get_contents(IntegrationWiring::MAP_FILE), true);
		$this->assertSame(LeafRegistry::class, $bindings[LeafRegistryInterface::class] ?? null);
		$this->assertArrayNotHasKey('OCA\OpenRegister\Service\Integration\LeafRegistryInterface', $bindings);
	}

	public function testTheFormerNameResolvesToTheContract(): void {
		$formerName = 'OCA\OpenRegister\Service\Integration\LeafRegistryInterface';

		$this->assertTrue(interface_exists($formerName));
		$this->assertSame(LeafRegistryInterface::class, (new ReflectionClass($formerName))->getName());
		$this->assertTrue(is_a(LeafRegistry::class, $formerName, true));
	}
}
