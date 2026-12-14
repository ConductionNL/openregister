<?php

/**
 * Tail test for ConfigurationDeploymentController::deploy(): a deployed set answers 201 with the deployment.
 *
 * The optional `name` reaches the deployment service, and the recorded
 * deployment comes back as created.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ConfigurationDeploymentController;
use OCA\OpenRegister\Db\ConfigurationDeployment;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftService;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationExplainer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationKeyRegistry;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentPreviewService;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ConfigurationDeploymentControllerFactory;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ConfigurationDeploymentController::class)]
#[UsesClass(ConfigurationKeyRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConfigDeploymentControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationScope::class)]
final class ConfigurationDeploymentControllerTailTest extends TestCase {

	public function testADeployedSetAnswersCreatedWithTheDeployment(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['name' => 'Release 12'][$key] ?? $default)
		);

		$deployment = $this->createMock(ConfigurationDeployment::class);
		$deployment->method('jsonSerialize')->willReturn(['uuid' => 'dep-1', 'name' => 'Release 12', 'changeCount' => 3]);
		$deployments = $this->createMock(DeploymentService::class);
		$deployments->expects($this->once())->method('deploy')->with('set-1', 'Release 12')->willReturn($deployment);

		$controller = ConfigurationDeploymentControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(ConfigurationDraftService::class),
			$this->createMock(DeploymentPreviewService::class),
			$deployments,
			$this->createMock(ConfigurationExplainer::class),
			new ConfigurationKeyRegistry()
		);

		$response = $controller->deploy('set-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['uuid' => 'dep-1', 'name' => 'Release 12', 'changeCount' => 3], $response->getData());
	}
}
