<?php

/**
 * Unit tests for RecordPdfServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RecordPdfReader;
use OCA\OpenRegister\Controller\Support\RecordPdfReading;
use OCA\OpenRegister\Controller\Support\RecordPdfRendering;
use OCA\OpenRegister\Controller\Support\RecordPdfRefusals;
use OCA\OpenRegister\Controller\Support\RecordPdfServices;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\Export\ExportGateInterface;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\RecordPdfReader::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RecordPdfReading::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RecordPdfRendering::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RecordPdfServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RecordPdfRefusals::class)]
class RecordPdfServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$userSession = $this->double(IUserSession::class);
		$objectService = $this->double(ObjectOperationsInterface::class);
		$exportGate = $this->double(ExportGateInterface::class);
		$exportService = $this->double(ExportService::class);
		$logger = $this->double(LoggerInterface::class);

		$services = new RecordPdfServices(
			reading: new RecordPdfReading(
				reader: new RecordPdfReader(
					userSession: $userSession,
					objectService: $objectService
				),
				exportGate: $exportGate
			),
			rendering: new RecordPdfRendering(
				exportService: $exportService,
				logger: $logger
			)
		);

		$this->assertSame($userSession, $services->userSession);
		$this->assertSame($objectService, $services->objectService);
		$this->assertSame($exportGate, $services->exportGate);
		$this->assertSame($exportService, $services->exportService);
		$this->assertInstanceOf(RecordPdfRefusals::class, $services->refusals);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The refusals on the bundle log a failed export through the rendering logger.
	 *
	 * @return void
	 */
	public function testRefusalsLogThroughTheRenderingLogger(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$services = new RecordPdfServices(
			reading: new RecordPdfReading(
				reader: new RecordPdfReader(
					userSession: $this->double(IUserSession::class),
					objectService: $this->double(ObjectOperationsInterface::class)
				),
				exportGate: $this->double(ExportGateInterface::class)
			),
			rendering: new RecordPdfRendering(
				exportService: $this->double(ExportService::class),
				logger: $logger
			)
		);

		$response = $services->refusals->forFailure(error: new RuntimeException('renderer down'));
		$this->assertSame(500, $response->getStatus());
	}//end testRefusalsLogThroughTheRenderingLogger()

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
