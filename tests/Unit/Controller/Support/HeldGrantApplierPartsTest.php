<?php

/**
 * Unit tests for HeldGrantApplier and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\HeldGrantApplier;
use OCA\OpenRegister\Controller\Support\HeldGrantCatalog;
use OCA\OpenRegister\Controller\Support\HeldGrantRecording;
use OCA\OpenRegister\Controller\Support\HeldGrantTargets;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\AuthorizationAuditService;
use OCA\OpenRegister\Service\RegisterServiceInterface;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandlerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 *
 * @covers \OCA\OpenRegister\Controller\Support\HeldGrantApplier
 * @covers \OCA\OpenRegister\Controller\Support\HeldGrantCatalog
 * @covers \OCA\OpenRegister\Controller\Support\HeldGrantRecording
 * @covers \OCA\OpenRegister\Controller\Support\HeldGrantTargets
 */
class HeldGrantApplierPartsTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$registers = $this->double(RegisterServiceInterface::class);
		$schemas = $this->double(SchemaMapperInterface::class);
		$registerCache = $this->double(RegisterCacheHandlerInterface::class);
		$accessLog = $this->double(AuthorizationAuditService::class);
		$logger = $this->double(LoggerInterface::class);

		$targets = new HeldGrantTargets(
			catalog: new HeldGrantCatalog(
				registers: $registers,
				schemas: $schemas
			),
			registerCache: $registerCache
		);
		$recording = new HeldGrantRecording(
			accessLog: $accessLog,
			logger: $logger
		);

		$this->assertInstanceOf(HeldGrantApplier::class, new HeldGrantApplier($targets, $recording));

		$this->assertSame($registers, $targets->catalog->registers);
		$this->assertSame($schemas, $targets->catalog->schemas);
		$this->assertSame($registerCache, $targets->registerCache);
		$this->assertSame($accessLog, $recording->accessLog);
		$this->assertSame($logger, $recording->logger);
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
