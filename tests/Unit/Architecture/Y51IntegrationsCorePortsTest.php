<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProvidersInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use PHPUnit\Framework\TestCase;

/**
 * The Integrations callers of Core reach it through lib/Kernel/Contracts/Core/ (Y51).
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
 */
final class Y51IntegrationsCorePortsTest extends TestCase {

	public function testTheObjectSourceRegistryIsBoundToTheProvidersPortByCore(): void {
		$this->assertTrue(is_subclass_of(ObjectSourceRegistry::class, ObjectSourceProvidersInterface::class));
		$this->assertSame(
			ObjectSourceRegistry::class,
			CoreServiceBindings::BINDINGS[ObjectSourceProvidersInterface::class] ?? null
		);
	}//end testTheObjectSourceRegistryIsBoundToTheProvidersPortByCore()

	public function testTheIntegrationWiringNoLongerNamesTheRegistryClass(): void {
		$source = (string) file_get_contents((string) (new \ReflectionClass(IntegrationWiring::class))->getFileName());
		$this->assertStringNotContainsString('ObjectSourceRegistry', $source);
		$this->assertStringContainsString('ObjectSourceProvidersInterface::class', $source);
	}//end testTheIntegrationWiringNoLongerNamesTheRegistryClass()
}//end class
