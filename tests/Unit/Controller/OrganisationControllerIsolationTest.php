<?php

/**
 * OrganisationController isolationVerify and isolationMetrics.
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

use OCA\OpenRegister\Controller\OrganisationController;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\TenantUsageMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationUsageService;
use OCA\OpenRegister\Service\TenantLifecycleService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\OrganisationControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The isolation report names every organisation by uuid; the metrics count them per lifecycle status.
 */
#[CoversClass(\OCA\OpenRegister\Controller\OrganisationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationAuditing::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
class OrganisationControllerIsolationTest extends TestCase {
	/**
	 * The organisation mapper double.
	 *
	 * @var OrganisationMapper&MockObject
	 */
	private OrganisationMapper&MockObject $organisations;

	private function controller(): OrganisationController {
		$this->organisations ??= $this->createMock(OrganisationMapper::class);
		return OrganisationControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(OrganisationService::class),
			$this->organisations,
			$this->createMock(LoggerInterface::class),
			$this->createMock(TenantLifecycleService::class),
			$this->createMock(TenantUsageMapper::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(OrganisationUsageService::class)
		);
	}

	private function organisation(?string $uuid, ?string $name, ?string $status = 'active'): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setName($name);
		$organisation->setStatus($status);
		return $organisation;
	}

	protected function setUp(): void {
		$this->organisations = $this->createMock(OrganisationMapper::class);
	}

	public function testTheIsolationReportNamesEveryOrganisationWithAUuid(): void {
		$this->organisations->method('findAll')->willReturn(
			[
				$this->organisation('u-1', 'Gemeente Zuiddrecht'),
				$this->organisation('u-2', null),
				$this->organisation(null, 'Zonder uuid'),
			]
		);

		$response = $this->controller()->isolationVerify();
		$data     = $response->getData();
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(2, $data['totalOrgs']);
		$this->assertSame('pass', $data['result']);
		$this->assertSame(['u-1' => 'Gemeente Zuiddrecht', 'u-2' => 'u-2'], $data['organisations']);
		$this->assertNotFalse(\DateTime::createFromFormat(\DateTimeInterface::ATOM, $data['timestamp']));
	}

	public function testTheMetricsCountOrganisationsPerStatus(): void {
		$this->organisations->method('findAll')->willReturn(
			[
				$this->organisation('a', 'A', 'active'),
				$this->organisation('b', 'B', null),
				$this->organisation('c', 'C', 'suspended'),
				$this->organisation('d', 'D', 'suspended'),
				$this->organisation('e', 'E', 'retained'),
				$this->organisation('f', 'F', 'unheard-of'),
			]
		);

		$data = $this->controller()->isolationMetrics()->getData();
		$this->assertSame(6, $data['totalOrganisations']);
		$this->assertSame(
			['active' => 2, 'provisioning' => 0, 'suspended' => 2, 'deprovisioning' => 0, 'archived' => 0, 'retained' => 1],
			$data['statusBreakdown']
		);
		$this->assertArrayHasKey('timestamp', $data);
	}

	public function testAFailingReadIsAnErrorResponse(): void {
		$this->organisations->method('findAll')->willThrowException(new RuntimeException('db down'));
		$this->assertSame(500, $this->controller()->isolationVerify()->getStatus());
		$this->assertSame(500, $this->controller()->isolationMetrics()->getStatus());
	}
}
