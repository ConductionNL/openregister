<?php

/**
 * Import rollback by job, the Baserow reader's format and the ODT converter's title, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder;
use OCA\OpenRegister\Db\AuditRecording\ImportedHistoryWriter;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Listener\NotifyPushBatch;
use OCA\OpenRegister\Service\Export\Odt\HtmlToOdt;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\ImportServiceCodecs;
use OCA\OpenRegister\Service\Import\ImportServiceRuntime;
use OCA\OpenRegister\Service\Import\ImportServiceStores;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Translation\TranslationCsvCodec;
use OCA\OpenRegister\Tests\Unit\Service\MigrationPack\PassThroughL10nTrait;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A rollback soft-deletes every object the job created, skips rows without an object and reports each failure.
 */
final class ImportRollbackAndLeftoverReadsTest extends TestCase {
	use PassThroughL10nTrait;

	/**
	 * A create audit row for an object.
	 *
	 * @param string|null $uuid The object uuid, or none.
	 *
	 * @return AuditTrail The row.
	 */
	private function created(?string $uuid): AuditTrail {
		$row = new AuditTrail();
		$row->setObjectUuid($uuid);

		return $row;
	}//end created()

	/**
	 * Rolling back a job soft-deletes each created object, skips rows without one and reports what failed.
	 *
	 * @return void
	 */
	public function testARollbackSoftDeletesWhatTheJobCreatedAndReportsFailures(): void {
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->expects($this->once())->method('findByImportJobId')->with('job-7', 'create')->willReturn(
			[$this->created(uuid: 'u-1'), $this->created(uuid: null), $this->created(uuid: ''), $this->created(uuid: 'u-2'), $this->created(uuid: 'u-3')]
		);
		$audit->expects($this->once())->method('tombstoneImportedHistory')->with('job-7')->willReturn(4);

		$deleted = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('deleteObject')->willReturnCallback(
			static function (ObjectDeletion $deletion) use (&$deleted): bool {
				if ($deletion->uuid === 'u-2') {
					throw new RuntimeException('locked by another user');
				}

				$deleted[] = $deletion->uuid;
				return true;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[ImportService] Failed to soft-delete object during import rollback',
			['importJobId' => 'job-7', 'objectUuid' => 'u-2', 'error' => 'locked by another user']
		);

		$service = new ImportService(
			new ImportServiceStores($this->createMock(SchemaMapper::class), $objects, new AuditTrailRecorder($audit), $this->createMock(ObjectWriterInterface::class), new ImportedHistoryWriter($audit)),
			new ImportServiceCodecs($this->createMock(TranslationCsvCodec::class), new MappingEngine($this->passThroughL10n())),
			new ImportServiceRuntime($this->createMock(ContainerInterface::class), new NotifyPushBatch(), $logger),
			$this->createMock(IGroupManager::class)
		);

		$report = $service->softDeleteByImportJobId('job-7');

		$this->assertSame(['u-1', 'u-3'], $deleted);
		$this->assertSame(
			[
				'importJobId' => 'job-7',
				'candidates'  => 5,
				'softDeleted' => ['u-1', 'u-3'],
				'errors'      => [['uuid' => 'u-2', 'error' => 'locked by another user']],
				'historyRemoved' => 4,
			],
			$report
		);
	}//end testARollbackSoftDeletesWhatTheJobCreatedAndReportsFailures()

	/**
	 * A failure to remove the imported history is reported, the soft-deleted objects stay reported.
	 *
	 * @return void
	 */
	public function testARollbackReportsAFailureToRemoveImportedHistory(): void {
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('findByImportJobId')->willReturn([$this->created(uuid: 'u-1')]);
		$audit->method('tombstoneImportedHistory')->willThrowException(new RuntimeException('ledger unavailable'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[ImportService] Failed to remove imported history during import rollback',
			['importJobId' => 'job-8', 'error' => 'ledger unavailable']
		);

		$stores = new ImportServiceStores(
			$this->createMock(SchemaMapper::class),
			$this->createMock(ObjectService::class),
			new AuditTrailRecorder($audit),
			$this->createMock(ObjectWriterInterface::class),
			new ImportedHistoryWriter($audit)
		);
		$service = new ImportService(
			$stores,
			new ImportServiceCodecs($this->createMock(TranslationCsvCodec::class), new MappingEngine($this->passThroughL10n())),
			new ImportServiceRuntime($this->createMock(ContainerInterface::class), new NotifyPushBatch(), $logger),
			$this->createMock(IGroupManager::class)
		);

		$report = $service->softDeleteByImportJobId('job-8');

		$this->assertSame(['u-1'], $report['softDeleted']);
		$this->assertSame(0, $report['historyRemoved']);
		$this->assertSame([['uuid' => '', 'error' => 'Imported history: ledger unavailable']], $report['errors']);
	}//end testARollbackReportsAFailureToRemoveImportedHistory()

	/**
	 * The Baserow reader names its product.
	 *
	 * @return void
	 */
	public function testTheBaserowReaderReadsBaserow(): void {
		$this->assertSame('baserow', (new BaserowBaseReader())->format());
	}//end testTheBaserowReaderReadsBaserow()

	/**
	 * The title is the first h1 of the last conversion; a later h1 does not replace it, a new conversion resets it.
	 *
	 * @return void
	 */
	public function testTheOdtTitleIsTheFirstHeadingOfTheLastConversion(): void {
		$converter = new HtmlToOdt();
		$this->assertSame('', $converter->title());

		$converter->convert('<html><body><h2>Inleiding</h2><h1>Besluit</h1><p>Toegekend.</p><h1>Bijlage</h1></body></html>');
		$this->assertSame('Besluit', $converter->title());

		$converter->convert('<html><body><p>Geen kop.</p></body></html>');
		$this->assertSame('', $converter->title());
	}//end testTheOdtTitleIsTheFirstHeadingOfTheLastConversion()
}//end class
