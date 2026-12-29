<?php

/**
 * Unit tests for the unclassified-processing counter.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ProcessingLogMapperInterface;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Service\AvgComplianceService;
use OCA\OpenRegister\Service\UnclassifiedProcessing;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * UnclassifiedProcessingTest.
 */
class UnclassifiedProcessingTest extends TestCase {


	/**
	 * Build the fallback activity with a uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Verwerkingsactiviteit The activity.
	 */
	private function activity(string $uuid): Verwerkingsactiviteit {
		$activity = new Verwerkingsactiviteit();
		$activity->setUuid($uuid);

		return $activity;
	}//end activity()


	/**
	 * Without the read-log mapper the count is 0.
	 *
	 * @return void
	 */
	public function testNoLogMapperCountsZero(): void {
		$vrw = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$vrw->expects(self::never())->method('findByCode');

		self::assertSame(0, (new UnclassifiedProcessing(logMapper: null, vrwMapper: $vrw))->count());
	}//end testNoLogMapperCountsZero()


	/**
	 * Without the activity resolver the count is 0.
	 *
	 * @return void
	 */
	public function testNoActivityMapperCountsZero(): void {
		$log = $this->createMock(ProcessingLogMapperInterface::class);
		$log->expects(self::never())->method('countByActivity');

		self::assertSame(0, (new UnclassifiedProcessing(logMapper: $log, vrwMapper: null))->count());
	}//end testNoActivityMapperCountsZero()


	/**
	 * Without a fallback activity the count is 0 and the log is not read.
	 *
	 * @return void
	 */
	public function testMissingFallbackActivityCountsZero(): void {
		$vrw = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$vrw->method('findByCode')->with(AvgComplianceService::FALLBACK_CODE)->willReturn(null);
		$log = $this->createMock(ProcessingLogMapperInterface::class);
		$log->expects(self::never())->method('countByActivity');

		self::assertSame(0, (new UnclassifiedProcessing(logMapper: $log, vrwMapper: $vrw))->count());
	}//end testMissingFallbackActivityCountsZero()


	/**
	 * The count is the one attributed to the fallback activity's uuid, not the others.
	 *
	 * @return void
	 */
	public function testCountsEntriesOfTheFallbackActivityOnly(): void {
		$vrw = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$vrw->method('findByCode')->with(AvgComplianceService::FALLBACK_CODE)->willReturn($this->activity('fallback-uuid'));
		$log = $this->createMock(ProcessingLogMapperInterface::class);
		$log->method('countByActivity')->willReturn(['fallback-uuid' => '7', 'other-uuid' => 40]);

		self::assertSame(7, (new UnclassifiedProcessing(logMapper: $log, vrwMapper: $vrw))->count());
	}//end testCountsEntriesOfTheFallbackActivityOnly()


	/**
	 * A fallback activity with no log entries counts 0.
	 *
	 * @return void
	 */
	public function testFallbackActivityWithoutEntriesCountsZero(): void {
		$vrw = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$vrw->method('findByCode')->willReturn($this->activity('fallback-uuid'));
		$log = $this->createMock(ProcessingLogMapperInterface::class);
		$log->method('countByActivity')->willReturn(['other-uuid' => 40]);

		self::assertSame(0, (new UnclassifiedProcessing(logMapper: $log, vrwMapper: $vrw))->count());
	}//end testFallbackActivityWithoutEntriesCountsZero()


	/**
	 * A failing lookup is thrown to the caller, which fails soft.
	 *
	 * @return void
	 */
	public function testFailingLookupIsThrownToTheCaller(): void {
		$vrw = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$vrw->method('findByCode')->willThrowException(new RuntimeException('db down'));
		$log = $this->createMock(ProcessingLogMapperInterface::class);

		$this->expectException(RuntimeException::class);
		(new UnclassifiedProcessing(logMapper: $log, vrwMapper: $vrw))->count();
	}//end testFailingLookupIsThrownToTheCaller()
}//end class
