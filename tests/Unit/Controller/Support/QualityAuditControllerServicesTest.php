<?php

/**
 * Unit tests for QualityAuditControllerServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AdministratorOnlyGate;
use OCA\OpenRegister\Controller\Support\QualityAuditActing;
use OCA\OpenRegister\Controller\Support\QualityAuditActions;
use OCA\OpenRegister\Controller\Support\QualityAuditControllerServices;
use OCA\OpenRegister\Controller\Support\QualityAuditReads;
use OCA\OpenRegister\Service\Quality\QualityAuditService;
use OCA\OpenRegister\Service\Quality\QualityAuditStores;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\QualityAuditActing::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\QualityAuditControllerServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\QualityAuditReads::class)]
class QualityAuditControllerServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$service = $this->double(QualityAuditService::class);
		$stores = $this->double(QualityAuditStores::class);
		$gate = $this->double(AdministratorOnlyGate::class);
		$actions = $this->double(QualityAuditActions::class);

		$services = new QualityAuditControllerServices(
			audits: new QualityAuditReads(
				service: $service,
				stores: $stores
			),
			acting: new QualityAuditActing(
				gate: $gate,
				actions: $actions
			)
		);

		$this->assertSame($service, $services->service);
		$this->assertSame($stores, $services->stores);
		$this->assertSame($gate, $services->gate);
		$this->assertSame($actions, $services->actions);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
