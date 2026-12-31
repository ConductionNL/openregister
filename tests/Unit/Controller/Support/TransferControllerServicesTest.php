<?php

/**
 * Unit tests for TransferControllerServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TransferControllerServices;
use OCA\OpenRegister\Controller\Support\TransferDispatch;
use OCA\OpenRegister\Controller\Support\TransferDueRecords;
use OCA\OpenRegister\Controller\Support\TransferExecution;
use OCA\OpenRegister\Controller\Support\TransferLists;
use OCA\OpenRegister\Service\Edepot\TransferListRunInterface;
use OCA\OpenRegister\Service\Edepot\TransferListServiceInterface;
use OCA\OpenRegister\Service\Edepot\TransferRecordServiceInterface;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\TransferControllerServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\TransferDispatch::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\TransferDueRecords::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\TransferExecution::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\TransferLists::class)]
class TransferControllerServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$transferRecords = $this->double(TransferRecordServiceInterface::class);
		$jobList = $this->double(IJobList::class);
		$logger = $this->double(LoggerInterface::class);
		$transferListService = $this->double(TransferListServiceInterface::class);
		$retention = $this->double(RetentionServiceInterface::class);
		$transferRun = $this->double(TransferListRunInterface::class);

		$services = new TransferControllerServices(
			execution: new TransferExecution(
				dispatch: new TransferDispatch(
					transferRecords: $transferRecords,
					jobList: $jobList
				),
				logger: $logger
			),
			lists: new TransferLists(
				transferListService: $transferListService,
				due: new TransferDueRecords(
					retention: $retention,
					transferRun: $transferRun
				)
			)
		);

		$this->assertSame($transferRecords, $services->transferRecords);
		$this->assertSame($jobList, $services->jobList);
		$this->assertSame($logger, $services->logger);
		$this->assertSame($transferListService, $services->transferListService);
		$this->assertSame($retention, $services->retention);
		$this->assertSame($transferRun, $services->transferRun);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$transferRecords = $this->double(TransferRecordServiceInterface::class);
		$jobList = $this->double(IJobList::class);
		$logger = $this->double(LoggerInterface::class);
		$transferListService = $this->double(TransferListServiceInterface::class);

		$services = new TransferControllerServices(
			execution: new TransferExecution(
				dispatch: new TransferDispatch(
					transferRecords: $transferRecords,
					jobList: $jobList
				),
				logger: $logger
			),
			lists: new TransferLists(
				transferListService: $transferListService,
				due: new TransferDueRecords()
			)
		);

		$this->assertNull($services->retention);
		$this->assertNull($services->transferRun);
	}//end testTheOptionalServicesDefaultToNull()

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
