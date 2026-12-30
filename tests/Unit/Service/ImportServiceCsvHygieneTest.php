<?php

/**
 * ImportService CSV hygiene: a CSV with control bytes is read from a cleaned
 * copy (and that is logged), and a collection hint whose slug cannot be read
 * is skipped without breaking the import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ImportRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ImportScope;
use OCA\OpenRegister\Listener\NotifyPushBatch;
use OCA\OpenRegister\Service\Import\ImportServiceCodecs;
use OCA\OpenRegister\Service\Import\ImportServiceRuntime;
use OCA\OpenRegister\Service\Import\ImportServiceStores;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Translation\TranslationCsvCodec;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * CSV control bytes and an unreadable collection hint.
 */
#[CoversClass(\OCA\OpenRegister\Service\ImportService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Import\CsvControlBytes::class)]
#[UsesClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportServiceStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportServiceCodecs::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportServiceRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Listener\NotifyPushBatch::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ImportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ImportScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ImportOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ImportMapping::class)]
#[UsesClass(\OCA\OpenRegister\Listener\CollectionHint::class)]
#[UsesClass(\OCA\OpenRegister\Listener\NotifyPushListener::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportValueCaster::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\MappedSheet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RowImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RefusedRowNumbers::class)]
class ImportServiceCsvHygieneTest extends TestCase {

	/**
	 * A CSV with control bytes imports its rows from a cleaned copy; a register
	 * whose slug throws only skips the push hint.
	 *
	 * @return void
	 */
	public function testControlBytesAreStrippedAndAnUnreadableHintIsSkipped(): void {
		$tmpFile = tempnam(sys_get_temp_dir(), 'or_csv_ctrl_');
		file_put_contents($tmpFile, "name,email\nJo\x01hn,john@test.nl\nJa\x07ne,jane@test.nl\n");

		$schema = new Schema();
		$schema->setTitle('Person');
		$schema->setSlug('person');
		$schema->setProperties(['name' => ['type' => 'string'], 'email' => ['type' => 'string']]);

		$register = new class extends Register {
			/**
			 * A slug that cannot be read.
			 *
			 * @return string|null Never returns.
			 *
			 * @throws RuntimeException Always.
			 */
			public function getSlug(): ?string {
				throw new RuntimeException('slug gone');
			}//end getSlug()
		};
		$register->setTitle('People');

		$saved         = null;
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('saveObjects')->willReturnCallback(
			static function (array $objects) use (&$saved): array {
				$saved = $objects;
				return ['saved' => [['@self' => ['id' => 'u1']], ['@self' => ['id' => 'u2']]], 'updated' => [], 'unchanged' => []];
			}
		);

		$codec = $this->createMock(TranslationCsvCodec::class);
		$codec->method('unflattenFromCsv')->willReturnCallback(static fn (array $row): array => $row);

		$logger = $this->createMock(LoggerInterface::class);
		$infos  = [];
		$logger->method('info')->willReturnCallback(static function (string $message, array $context = []) use (&$infos): void {
			$infos[$message] = $context;
		});
		$debugs = [];
		$logger->method('debug')->willReturnCallback(static function (string $message, array $context = []) use (&$debugs): void {
			$debugs[$message] = $context;
		});

		$service = new ImportService(
			new ImportServiceStores($this->createMock(SchemaMapper::class), $objectService, $this->createMock(AuditRecorderInterface::class), $this->createMock(ObjectWriterInterface::class), $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ImportedHistoryWriterInterface::class)),
			new ImportServiceCodecs($codec, $this->createMock(MappingEngine::class)),
			new ImportServiceRuntime($this->createMock(ContainerInterface::class), new NotifyPushBatch(), $logger),
			$this->createMock(IGroupManager::class)
		);

		try {
			$service->importFromCsv(request: new ImportRequest(filePath: $tmpFile, scope: new ImportScope(register: $register, schema: $schema)));
		} finally {
			@unlink($tmpFile);
		}

		$this->assertSame(['John', 'Jane'], array_column($saved, 'name'));
		$this->assertSame(2, $infos['[ImportService] Removed control bytes from the CSV file before import']['removed']);
		$this->assertSame('slug gone', $debugs['[ImportService] Could not queue notify_push collection hint']['error']);
	}//end testControlBytesAreStrippedAndAnUnreadableHintIsSkipped()
}//end class
