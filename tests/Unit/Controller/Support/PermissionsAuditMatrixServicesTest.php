<?php

/**
 * Unit tests for PermissionsAuditMatrix and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\PermissionsAuditDispatch;
use OCA\OpenRegister\Controller\Support\PermissionsAuditMatrix;
use OCA\OpenRegister\Controller\Support\PermissionsAuditRows;
use OCA\OpenRegister\Controller\Support\PermissionsAuditStamp;
use OCA\OpenRegister\Controller\Support\PermissionsAuditTrail;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixExporter;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixSubjects;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\PermissionsAuditDispatch::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\PermissionsAuditMatrix::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\PermissionsAuditRows::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\PermissionsAuditStamp::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\PermissionsAuditTrail::class)]
class PermissionsAuditMatrixServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$exporter = $this->double(PermissionMatrixExporter::class);
		$subjects = $this->double(PermissionMatrixSubjects::class);
		$dispatcher = $this->double(IEventDispatcher::class);
		$userSession = $this->double(IUserSession::class);
		$config = $this->double(IConfig::class);
		$time = $this->double(ITimeFactory::class);

		$services = new PermissionsAuditMatrix(
			rows: new PermissionsAuditRows(
				exporter: $exporter,
				subjects: $subjects
			),
			audit: new PermissionsAuditTrail(
				dispatch: new PermissionsAuditDispatch(
					dispatcher: $dispatcher,
					userSession: $userSession
				),
				stamp: new PermissionsAuditStamp(
					config: $config,
					time: $time
				)
			)
		);

		$this->assertSame($exporter, $services->exporter);
		$this->assertSame($subjects, $services->subjects);
		$this->assertSame($dispatcher, $services->dispatcher);
		$this->assertSame($userSession, $services->userSession);
		$this->assertSame($config, $services->config);
		$this->assertSame($time, $services->time);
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
