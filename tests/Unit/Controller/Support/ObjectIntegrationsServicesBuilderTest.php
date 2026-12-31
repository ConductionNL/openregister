<?php

/**
 * Tests for ObjectIntegrationsServicesBuilder: the bundle built from the container.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Controller\Support\ObjectIntegrationsServicesBuilder;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(ObjectIntegrationsServicesBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectIntegrationsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectIntegrationsDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectIntegrationsAccess::class)]
final class ObjectIntegrationsServicesBuilderTest extends TestCase {

	public function testTheBundleTakesEveryCollaboratorFromTheContainer(): void {
		$asked = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$asked): object {
				$asked[] = $id;
				return $this->createMock($id);
			}
		);

		(new ObjectIntegrationsServicesBuilder())->build($container);

		$this->assertContains(IntegrationCatalogueInterface::class, $asked);
		$this->assertContains('Psr\Log\LoggerInterface', $asked);
		$this->assertCount(7, $asked);
	}
}
