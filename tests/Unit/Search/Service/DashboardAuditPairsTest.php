<?php

/**
 * The dashboard's audit totals per register/schema pair: read once, answered from, forgotten.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use OCA\OpenRegister\Search\Service\DashboardAuditPairs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(DashboardAuditPairs::class)]
final class DashboardAuditPairsTest extends TestCase {

	private const EVERY_PAIR = [
		'1' => ['10' => ['total' => 3, 'size' => 30], '11' => ['total' => 2, 'size' => 20]],
		'2' => ['20' => ['total' => 5, 'size' => 50]],
		'9' => ['99' => ['total' => 7, 'size' => 70]],
	];

	public function testEveryPairAnswersEveryScopeWithoutAnotherCount(): void {
		$reader = $this->createMock(AuditReaderInterface::class);
		$reader->method('statisticsTotalsOfEveryPair')->willReturn(self::EVERY_PAIR);
		$reader->expects($this->never())->method('statisticsTotals');
		$pairs = new DashboardAuditPairs($reader, new NullLogger());
		$pairs->read([]);

		$this->assertSame(['total' => 17, 'size' => 170], $pairs->totalsOf(null, null));
		$this->assertSame(['total' => 5, 'size' => 50], $pairs->totalsOf(1, null));
		$this->assertSame(['total' => 2, 'size' => 20], $pairs->totalsOf(1, 11));
		$this->assertSame(['total' => 0, 'size' => 0], $pairs->totalsOf(1, 12));
	}

	public function testOrphanedTotalsSumThePairsOutsideEveryValidCombination(): void {
		$reader = $this->createMock(AuditReaderInterface::class);
		$reader->method('statisticsTotalsOfEveryPair')->willReturn(self::EVERY_PAIR);
		$pairs = new DashboardAuditPairs($reader, new NullLogger());
		$pairs->read([]);

		$valid = [['register' => 1, 'schema' => 10], ['register' => 1, 'schema' => 11], ['register' => 2, 'schema' => 20]];

		$this->assertSame(['total' => 7, 'size' => 70], $pairs->orphanedTotals($valid));
	}

	public function testWithoutHeldPairsEachScopeIsCountedOnce(): void {
		$reader = $this->createMock(AuditReaderInterface::class);
		$reader->expects($this->once())->method('statisticsTotals')
			->with($this->callback(static fn (AuditStatisticsScope $scope): bool => $scope->registerId === 4 && $scope->schemaId === 40))
			->willReturn(['total' => 8, 'size' => 80]);
		$pairs = new DashboardAuditPairs($reader, new NullLogger());

		$this->assertSame(['total' => 8, 'size' => 80], $pairs->totalsOf(4, 40));
	}

	public function testAFailedPerRegisterReadFallsBackToCountingAndForgetDropsThePairs(): void {
		$register = new Register();
		$register->setId(1);
		$reader = $this->createMock(AuditReaderInterface::class);
		$reader->method('statisticsTotalsOfEveryPair')->willReturn(null);
		$reader->method('statisticsTotalsPerPair')->willReturnOnConsecutiveCalls(
			$this->throwException(new RuntimeException('no per-pair read')),
			['1' => ['10' => ['total' => 3, 'size' => 30]]]
		);
		$reader->method('statisticsTotals')->willReturn(['total' => 1, 'size' => 1]);
		$pairs = new DashboardAuditPairs($reader, new NullLogger());

		$pairs->read([$register]);
		$this->assertSame(['total' => 1, 'size' => 1], $pairs->totalsOf(1, 10), 'a failed read counts the scope itself');

		$pairs->read([$register]);
		$this->assertSame(['total' => 3, 'size' => 30], $pairs->totalsOf(1, 10), 'the listed registers answer their own pairs');
		$this->assertSame(['total' => 1, 'size' => 1], $pairs->totalsOf(null, null), 'a partial read does not answer everything');

		$pairs->forget();
		$this->assertSame(['total' => 1, 'size' => 1], $pairs->totalsOf(1, 10), 'forgotten pairs are counted again');
	}
}
