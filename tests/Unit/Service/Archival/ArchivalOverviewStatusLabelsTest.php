<?php

/**
 * Every stored destruction-list and transfer status reads as its own label on the Archival page.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\ArchivalDestructionOverview;
use OCA\OpenRegister\Service\Archival\ArchivalDisplayNames;
use OCA\OpenRegister\Service\Archival\ArchivalOverviewService;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionOverview;
use OCA\OpenRegister\Service\Archival\ArchivalSelectionListOverview;
use OCA\OpenRegister\Service\Archival\ArchivalTransferOverview;
use OCA\OpenRegister\Service\Archival\DestructionListCreator;
use OCA\OpenRegister\Service\Archival\DestructionListRepository;
use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\SelectielijstImportService;
use OCA\OpenRegister\Service\Edepot\TransferListServiceInterface;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCA\OpenRegister\Service\RetentionService;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCP\IL10N;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Archival\ArchivalOverviewService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DestructionReviewService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDestructionOverview::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDisplayNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalRetentionOverview::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalSelectionListOverview::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalTransferOverview::class)]
class ArchivalOverviewStatusLabelsTest extends TestCase {

	/**
	 * The overview over the given destruction lists and transfer lists.
	 *
	 * @param array<int, ObjectEntity>         $lists     The stored destruction lists.
	 * @param array<int, array<string, mixed>> $transfers The stored transfer lists.
	 *
	 * @return array<string, mixed> The overview.
	 */
	private function overview(array $lists, array $transfers): array {
		$repository = $this->createMock(DestructionListRepository::class);
		$repository->method('isConfigured')->willReturn(true);
		$repository->method('findLists')->willReturn($lists);

		$retention = $this->createMock(RetentionService::class);
		$retention->method('scanObjectsWithRetention')->willReturn(['objects' => [], 'scanned' => 0, 'truncated' => false]);

		$transferRecords = $this->createMock(TransferRecordService::class);
		$transferRecords->method('listTransferLists')->willReturn($transfers);

		$selectielijst = $this->createMock(SelectielijstImportService::class);
		$selectielijst->method('versions')->willReturn([]);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $params = []): string => vsprintf($text, $params));
		$l10n->method('n')->willReturnCallback(
			fn (string $one, string $many, int $count): string => str_replace('%n', (string) $count, ($count === 1 ? $one : $many))
		);

		$names = new ArchivalDisplayNames($this->createMock(IUserManager::class));
		$logger = $this->createMock(LoggerInterface::class);
		$service = new ArchivalOverviewService(
			new ArchivalDestructionOverview($repository, new DestructionReviewService(), $names, $l10n),
			new ArchivalRetentionOverview($retention, $this->createMock(DestructionListCreator::class), $names, $logger),
			new ArchivalTransferOverview($transferRecords, $l10n),
			new ArchivalSelectionListOverview($selectielijst, $this->createMock(ArchivalSettingsInterface::class), $l10n, $logger)
		);

		return $service->overview();
	}//end overview()

	/**
	 * A destruction list in the given status.
	 *
	 * @param string $status    The stored status.
	 * @param string $createdAt When it was drawn up, which orders the rows.
	 *
	 * @return ObjectEntity The list.
	 */
	private function destructionList(string $status, string $createdAt): ObjectEntity {
		$list = new ObjectEntity();
		$list->setUuid('list-' . $status);
		$list->setName('List ' . $status);
		$list->setObject(['status' => $status, 'createdAt' => $createdAt, 'objects' => []]);

		return $list;
	}//end destructionList()

	/**
	 * Each destruction-list status has its own label; a status the page does not know shows as stored.
	 *
	 * @return void
	 */
	public function testEveryDestructionListStatusHasItsLabel(): void {
		$expected = [
			DestructionServiceInterface::STATUS_IN_REVIEW => 'Awaiting approval',
			DestructionServiceInterface::STATUS_AWAITING_SECOND => 'Awaiting second approval',
			DestructionServiceInterface::STATUS_APPROVED => 'Approved',
			DestructionServiceInterface::STATUS_REJECTED => 'Rejected',
			DestructionServiceInterface::STATUS_COMPLETED => 'Destroyed',
			'archived_elsewhere' => 'archived_elsewhere',
		];

		$lists = [];
		$day = 1;
		foreach (array_keys($expected) as $status) {
			$lists[] = $this->destructionList(status: $status, createdAt: sprintf('2026-10-%02dT09:00:00+00:00', $day++));
		}

		$labels = [];
		foreach ($this->overview(lists: $lists, transfers: [])['destructionLists'] as $row) {
			$labels[$row['status']] = $row['statusLabel'];
		}

		ksort($labels);
		ksort($expected);
		$this->assertSame($expected, $labels);
	}//end testEveryDestructionListStatusHasItsLabel()

	/**
	 * Each transfer status has its own label; a status the page does not know shows as stored.
	 *
	 * @return void
	 */
	public function testEveryTransferStatusHasItsLabel(): void {
		$expected = [
			TransferListServiceInterface::STATUS_IN_REVIEW => 'Awaiting approval',
			TransferListServiceInterface::STATUS_APPROVED => 'Approved',
			TransferListServiceInterface::STATUS_REJECTED => 'Rejected',
			TransferListServiceInterface::STATUS_IN_PROGRESS => 'Transferring',
			TransferListServiceInterface::STATUS_COMPLETED => 'Transferred',
			TransferListServiceInterface::STATUS_PARTIALLY_FAILED => 'Partly failed',
			TransferListServiceInterface::STATUS_FAILED => 'Failed',
			'queued_elsewhere' => 'queued_elsewhere',
		];

		$transfers = [];
		$day = 1;
		foreach (array_keys($expected) as $status) {
			$transfers[] = [
				'uuid' => 'transfer-' . $status,
				'status' => $status,
				'objectCount' => 1,
				'createdAt' => sprintf('2026-10-%02dT08:00:00+00:00', $day++),
			];
		}

		$labels = [];
		foreach ($this->overview(lists: [], transfers: $transfers)['transfers'] as $row) {
			$labels[$row['status']] = $row['statusLabel'];
		}

		ksort($labels);
		ksort($expected);
		$this->assertSame($expected, $labels);
	}//end testEveryTransferStatusHasItsLabel()
}//end class
