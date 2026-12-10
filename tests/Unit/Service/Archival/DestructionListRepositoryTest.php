<?php

/**
 * The destruction list repository fails soft: an unreadable configuration or list store reads as nothing,
 * and a list without a certificate is named, not dropped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicListRequest;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Archival\ArchivalRegisterMappers;
use OCA\OpenRegister\Service\Archival\DestructionListRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class DestructionListRepositoryTest extends TestCase {

	/**
	 * The list and certificate store (reads).
	 *
	 * @var ObjectReaderInterface&MockObject
	 */
	private ObjectReaderInterface&MockObject $objects;

	/**
	 * The list store (writes).
	 *
	 * @var ObjectWriterInterface&MockObject
	 */
	private ObjectWriterInterface&MockObject $writer;

	/**
	 * The archival settings.
	 *
	 * @var ArchivalSettingsInterface&MockObject
	 */
	private ArchivalSettingsInterface&MockObject $settings;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The repository under test.
	 *
	 * @var DestructionListRepository
	 */
	private DestructionListRepository $repository;

	protected function setUp(): void {
		$this->objects  = $this->createMock(ObjectReaderInterface::class);
		$this->writer   = $this->createMock(ObjectWriterInterface::class);
		$this->settings = $this->createMock(ArchivalSettingsInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn(new Register());
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());

		$this->repository = new DestructionListRepository(
			mappers: new ArchivalRegisterMappers(new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class)), $this->objects, $this->writer),
			settingsHandler: $this->settings,
			logger: $this->logger
		);
	}//end setUp()

	private function list(string $uuid, array $data): ObjectEntity {
		$list = new ObjectEntity();
		$list->setUuid($uuid);
		$list->setObject($data);

		return $list;
	}//end list()

	public function testUnreadableSettingsMeanNotConfigured(): void {
		$this->settings->method('getArchivalSettingsOnly')->willThrowException(new RuntimeException('config gone'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('config gone'));

		self::assertFalse($this->repository->isConfigured());
	}//end testUnreadableSettingsMeanNotConfigured()

	public function testConfiguredNeedsBothRegisterAndSchema(): void {
		$this->settings->method('getArchivalSettingsOnly')->willReturnOnConsecutiveCalls(
			['destructionListRegister' => 3, 'destructionListSchema' => 7],
			['destructionListRegister' => 3],
			['destructionListSchema' => 7]
		);

		self::assertTrue($this->repository->isConfigured());
		self::assertFalse($this->repository->isConfigured());
		self::assertFalse($this->repository->isConfigured());
	}//end testConfiguredNeedsBothRegisterAndSchema()

	public function testWithoutAConfiguredScopeThereAreNoLists(): void {
		$this->settings->method('getArchivalSettingsOnly')->willReturn(['destructionListRegister' => 3]);
		$this->objects->expects($this->never())->method('findAllListed');

		self::assertSame([], $this->repository->findLists());
	}//end testWithoutAConfiguredScopeThereAreNoLists()

	public function testAListStoreThatFailsReadsAsNoListsAndIsLogged(): void {
		$this->settings->method('getArchivalSettingsOnly')->willReturn(['destructionListRegister' => 3, 'destructionListSchema' => 7]);
		$this->objects->method('findAllListed')->willThrowException(new RuntimeException('table missing'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('table missing'));

		self::assertSame([], $this->repository->findLists(statuses: ['executed']));
	}//end testAListStoreThatFailsReadsAsNoListsAndIsLogged()

	public function testAnExecutedListWithoutACertificateIsNamedAsMissing(): void {
		$this->settings->method('getArchivalSettingsOnly')->willReturn(['destructionListRegister' => 3, 'destructionListSchema' => 7]);
		$this->objects->method('findAllListed')->willReturn(
			[
				$this->list('list-1', ['status' => 'executed']),
				$this->list('list-2', ['status' => 'executed', 'certificateUuid' => '']),
				$this->list('list-3', ['status' => 'executed', 'certificateUuid' => 'cert-gone']),
			]
		);
		$this->objects->expects($this->once())->method('findUnscoped')->with('cert-gone')->willThrowException(new RuntimeException('not found'));

		self::assertSame(['results' => [], 'missing' => ['list-1', 'list-2', 'list-3']], $this->repository->findCertificates());
	}//end testAnExecutedListWithoutACertificateIsNamedAsMissing()

	public function testOneListsCertificatesAreTheOnlyOnesAsked(): void {
		$this->settings->method('getArchivalSettingsOnly')->willReturn(['destructionListRegister' => 3, 'destructionListSchema' => 7]);
		$this->objects->method('findAllListed')->willReturn(
			[
				$this->list('list-1', ['status' => 'executed', 'certificateUuid' => 'cert-1']),
				$this->list('list-2', ['status' => 'executed', 'certificateUuid' => 'cert-2']),
			]
		);
		$this->objects->expects($this->once())->method('findUnscoped')->with('cert-2')
			->willReturn($this->list('cert-2', ['destructionDate' => '2026-11-30']));

		$found = $this->repository->findCertificates(listUuid: 'list-2');

		self::assertSame([], $found['missing']);
		self::assertSame([['id' => 'cert-2', 'destructionDate' => '2026-11-30', 'uuid' => 'cert-2', 'destructionListUuid' => 'list-2']], $found['results']);
	}//end testOneListsCertificatesAreTheOnlyOnesAsked()

	public function testSaveWritesTheNewDataThroughTheMapper(): void {
		$list = $this->list('list-1', ['status' => 'pending']);
		$this->writer->expects($this->once())->method('update')->with(
			$this->callback(static fn (ObjectEntity $saved): bool => $saved->getObject()['status'] === 'approved')
		);

		$this->repository->save(list: $list, listData: ['status' => 'approved']);
	}//end testSaveWritesTheNewDataThroughTheMapper()

	public function testNoStatusesOrAnEmptySetListsEveryListAndANamedSetFilters(): void {
		$this->settings->method('getArchivalSettingsOnly')->willReturn(['destructionListRegister' => 3, 'destructionListSchema' => 7]);
		$filters = [];
		$this->objects->expects($this->exactly(3))->method('findAllListed')->willReturnCallback(
			static function (MagicListRequest $request) use (&$filters): array {
				$filters[] = $request->query->filters;

				return [];
			}
		);

		self::assertSame([], $this->repository->findLists());
		self::assertSame([], $this->repository->findLists(statuses: []));
		self::assertSame([], $this->repository->findLists(statuses: ['approved']));
		self::assertSame([[], [], ['status' => ['approved']]], $filters);
	}//end testNoStatusesOrAnEmptySetListsEveryListAndANamedSetFilters()
}//end class
