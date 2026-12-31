<?php

/**
 * Tests for the archival overview's e-Depot transfer rows and fact card.
 *
 * Pins `ArchivalTransferOverview::rows()` (newest first, uuid and record count
 * fallbacks, completion time only from an array result, the last attempt, the
 * status label with an unknown status passed through) and `facts()` (the last
 * completed transfer, the last failure of either failed status, nulls when
 * nothing was transferred).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\ArchivalTransferOverview;
use OCA\OpenRegister\Service\Edepot\TransferListService;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ArchivalTransferOverview.
 */
class ArchivalTransferOverviewTest extends TestCase {

	private TransferRecordService&MockObject $transfers;

	private ArchivalTransferOverview $overview;

	protected function setUp(): void {
		parent::setUp();
		$this->transfers = $this->createMock(TransferRecordService::class);
		$l10n            = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$l10n->method('n')->willReturnCallback(
			static fn (string $singular, string $plural, int $count): string => ($count === 1 ? '1 record' : $count . ' records')
		);
		$this->overview = new ArchivalTransferOverview($this->transfers, $l10n);
	}

	public function testRowsAreSortedNewestFirstAndCarryTheStatusLabel(): void {
		$this->transfers->method('listTransferLists')->willReturn([
			['uuid' => 'old', 'status' => TransferListService::STATUS_APPROVED, 'createdAt' => '2026-01-01', 'objectCount' => 3],
			['uuid' => 'new', 'status' => TransferListService::STATUS_IN_REVIEW, 'createdAt' => '2026-03-01', 'objectCount' => 5],
		]);

		$rows = $this->overview->rows();

		$this->assertSame(['new', 'old'], array_column($rows, 'uuid'));
		$this->assertSame(['Awaiting approval', 'Approved'], array_column($rows, 'statusLabel'));
		$this->assertSame([5, 3], array_column($rows, 'recordCount'));
	}

	public function testEveryKnownStatusHasItsLabelAndAnUnknownOneIsShownAsIs(): void {
		$statuses = [
			TransferListService::STATUS_IN_REVIEW => 'Awaiting approval',
			TransferListService::STATUS_APPROVED => 'Approved',
			TransferListService::STATUS_REJECTED => 'Rejected',
			TransferListService::STATUS_IN_PROGRESS => 'Transferring',
			TransferListService::STATUS_COMPLETED => 'Transferred',
			TransferListService::STATUS_PARTIALLY_FAILED => 'Partly failed',
			TransferListService::STATUS_FAILED => 'Failed',
			'something-new' => 'something-new',
		];
		$lists = [];
		foreach (array_keys($statuses) as $index => $status) {
			$lists[] = ['uuid' => 'u' . $index, 'status' => $status, 'createdAt' => sprintf('2026-01-%02d', ($index + 1))];
		}
		$this->transfers->method('listTransferLists')->willReturn($lists);

		$byStatus = array_column($this->overview->rows(), 'statusLabel', 'status');

		$this->assertEquals($statuses, $byStatus);
	}

	public function testRowFallsBackToIdAndReferenceCountAndReadsTheCompletionAndLastAttempt(): void {
		$this->transfers->method('listTransferLists')->willReturn([
			[
				'id' => 'by-id',
				'status' => TransferListService::STATUS_COMPLETED,
				'createdAt' => '2026-02-01',
				'objectReferences' => ['a', 'b'],
				'packageFormat' => 'sip',
				'transferResult' => ['completedAt' => '2026-02-02'],
				'attempts' => [['timestamp' => 't1'], ['timestamp' => 't2']],
			],
			['status' => 'x', 'createdAt' => '2026-01-01', 'transferResult' => 'not-an-array', 'attempts' => []],
		]);

		[$first, $second] = $this->overview->rows();

		$this->assertSame('by-id', $first['uuid']);
		$this->assertSame(2, $first['recordCount']);
		$this->assertSame('sip', $first['packageFormat']);
		$this->assertSame('2026-02-02', $first['completedAt']);
		$this->assertSame(['timestamp' => 't2'], $first['lastAttempt']);
		$this->assertNull($second['uuid']);
		$this->assertSame(0, $second['recordCount']);
		$this->assertNull($second['completedAt']);
		$this->assertNull($second['lastAttempt']);
	}

	public function testFactsDescribeTheNewestCompletedTransferAndTheNewestFailure(): void {
		$rows = [
			['status' => TransferListService::STATUS_PARTIALLY_FAILED, 'statusLabel' => 'Partly failed', 'createdAt' => '2026-04-01', 'lastAttempt' => ['timestamp' => '2026-04-02']],
			['status' => TransferListService::STATUS_COMPLETED, 'completedAt' => '2026-03-02', 'createdAt' => '2026-03-01', 'recordCount' => 12, 'packageFormat' => 'sip'],
			['status' => TransferListService::STATUS_COMPLETED, 'completedAt' => '2026-01-02', 'createdAt' => '2026-01-01', 'recordCount' => 1, 'packageFormat' => 'old'],
			['status' => TransferListService::STATUS_FAILED, 'statusLabel' => 'Failed', 'createdAt' => '2026-02-01', 'lastAttempt' => null],
		];

		$this->assertSame(
			[
				'lastTransferAt' => '2026-03-02',
				'lastTransferRecords' => '12 records',
				'packageFormat' => 'sip',
				'lastFailure' => 'Partly failed',
				'lastFailureAt' => '2026-04-02',
			],
			$this->overview->facts($rows)
		);
	}

	public function testFactsFallBackToCreationDatesAndAreNullWithoutTransfers(): void {
		$withoutCompletion = [
			['status' => TransferListService::STATUS_COMPLETED, 'createdAt' => '2026-05-01', 'completedAt' => null, 'recordCount' => 1, 'packageFormat' => null],
			['status' => TransferListService::STATUS_FAILED, 'statusLabel' => 'Failed', 'createdAt' => '2026-04-01', 'lastAttempt' => null],
		];
		$facts = $this->overview->facts($withoutCompletion);
		$this->assertSame('2026-05-01', $facts['lastTransferAt']);
		$this->assertSame('1 record', $facts['lastTransferRecords']);
		$this->assertSame('2026-04-01', $facts['lastFailureAt']);

		$this->assertSame(
			['lastTransferAt' => null, 'lastTransferRecords' => null, 'packageFormat' => null, 'lastFailure' => null, 'lastFailureAt' => null],
			$this->overview->facts([])
		);
	}
}
