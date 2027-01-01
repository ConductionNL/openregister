<?php

/**
 * Unit tests for AuditTrailLog and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AuditTrailLog;
use OCA\OpenRegister\Controller\Support\AuditTrailLogHashing;
use OCA\OpenRegister\Controller\Support\AuditTrailLogging;
use OCA\OpenRegister\Controller\Support\AuditTrailReading;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use OCA\OpenRegister\Service\Audit\AuditTrailPageServiceInterface;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;
use OCA\OpenRegister\Service\LogService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 *
 * @covers \OCA\OpenRegister\Controller\Support\AuditTrailLog
 * @covers \OCA\OpenRegister\Controller\Support\AuditTrailLogHashing
 * @covers \OCA\OpenRegister\Controller\Support\AuditTrailLogging
 * @covers \OCA\OpenRegister\Controller\Support\AuditTrailReading
 */
class AuditTrailLogTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$readableLister = $this->double(ReadableAuditTrailListerInterface::class);
		$auditPage = $this->double(AuditTrailPageServiceInterface::class);
		$logService = $this->double(LogService::class);
		$auditHashService = $this->double(AuditHashServiceInterface::class);
		$logger = $this->double(LoggerInterface::class);

		$services = new AuditTrailLog(
			reading: new AuditTrailReading(
				readableLister: $readableLister,
				auditPage: $auditPage
			),
			logging: new AuditTrailLogging(
				log: new AuditTrailLogHashing(
					logService: $logService,
					auditHashService: $auditHashService
				),
				logger: $logger
			)
		);

		$this->assertSame($readableLister, $services->readableLister);
		$this->assertSame($auditPage, $services->auditPage);
		$this->assertSame($logService, $services->logService);
		$this->assertSame($auditHashService, $services->auditHashService);
		$this->assertSame($logger, $services->logger);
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
