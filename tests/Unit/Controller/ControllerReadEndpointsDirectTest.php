<?php

/**
 * Direct tests for thin read endpoints no test called.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Calculation\CalculationTrialService;
use OCA\OpenRegister\Service\Calculation\OperatorCatalogue;
use OCA\OpenRegister\Service\Config\FederatedConfigAccess;
use OCA\OpenRegister\Service\Config\FederatedConfigServiceInterface;
use OCA\OpenRegister\Tests\Unit\Controller\Support\CalculationsControllerFactory;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FederatedConfigControllerFactory;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * The shareable configuration types, the instance public key and the operator catalogue are answered as read.
 */
#[CoversClass(\OCA\OpenRegister\Controller\FederatedConfigController::class)]
#[CoversClass(\OCA\OpenRegister\Controller\CalculationsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CalculationsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederatedConfigControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\OperatorCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigAccess::class)]
class ControllerReadEndpointsDirectTest extends TestCase {
	public function testTheShareableTypesAreAnsweredAsTheServiceReadsThem(): void {
		$service = $this->createMock(FederatedConfigServiceInterface::class);
		$service->expects($this->once())->method('types')->willReturn([['id' => 'register'], ['id' => 'flow']]);

		$response = $this->federated($service)->types();
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['types' => [['id' => 'register'], ['id' => 'flow']]], $response->getData());
	}

	public function testThePublicKeyIsAnsweredUnderItsName(): void {
		$service = $this->createMock(FederatedConfigServiceInterface::class);
		$service->expects($this->once())->method('publicKey')->willReturn('-----BEGIN PUBLIC KEY-----');

		$response = $this->federated($service)->publicKey();
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['publicKey' => '-----BEGIN PUBLIC KEY-----'], $response->getData());
	}

	public function testTheOperatorsAreTheCatalogueWithItsCategories(): void {
		$catalogue  = new OperatorCatalogue();
		$controller = CalculationsControllerFactory::create(
			$this->createMock(IRequest::class),
			$catalogue,
			(new ReflectionClass(CalculationTrialService::class))->newInstanceWithoutConstructor(),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class)
		);

		$response = $controller->operators();
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['operators' => $catalogue->all(), 'categories' => $catalogue->categories()], $response->getData());
		$this->assertNotEmpty($response->getData()['operators']);
		$this->assertNotEmpty($response->getData()['categories']);
	}

	private function federated(FederatedConfigServiceInterface $service): \OCA\OpenRegister\Controller\FederatedConfigController {
		return FederatedConfigControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$service,
			new FederatedConfigAccess($this->createMock(IGroupManager::class), $this->createMock(\OCP\IAppConfig::class)),
			new ControllerSession(
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class),
				logger: $this->createMock(LoggerInterface::class),
			),
			$this->createMock(IConfig::class)
		);
	}
}
