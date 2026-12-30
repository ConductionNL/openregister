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
use OCA\OpenRegister\Kernel\Contracts\Core\ImportedHistoryWriterInterface;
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

/**
 * A CSV import reports how many rows were created and which rows were refused.
 */
#[CoversClass(\OCA\OpenRegister\Service\ImportService::class)]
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
class ImportServiceCsvOutcomeTest extends TestCase {

	/**
	 * Import a CSV of the given rows through a save that refuses every row whose email has no "@".
	 *
	 * @param list<array{0: string, 1: string}> $rows The name and email of each row.
	 *
	 * @return array The summary of the one sheet.
	 */
	private function importRows(array $rows): array {
		$lines = ['name,email'];
		foreach ($rows as [$name, $email]) {
			$lines[] = $name.','.$email;
		}

		$tmpFile = tempnam(sys_get_temp_dir(), 'or_csv_out_');
		file_put_contents($tmpFile, implode("\n", $lines)."\n");

		$schema = new Schema();
		$schema->setTitle('Person');
		$schema->setSlug('person');
		$schema->setProperties(['name' => ['type' => 'string'], 'email' => ['type' => 'string']]);
		$register = new Register();
		$register->setTitle('People');

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('saveObjects')->willReturnCallback(
			static function (array $objects): array {
				$result = ['saved' => [], 'updated' => [], 'unchanged' => [], 'invalid' => []];
				foreach ($objects as $index => $object) {
					if (str_contains((string)($object['email'] ?? ''), '@') === true) {
						$result['saved'][] = ['@self' => ['id' => 'id-'.$index], 'name' => $object['name']];
						continue;
					}

					$result['invalid'][] = [
						'object' => $object,
						'index' => $index,
						'error' => 'email is not valid',
						'type' => 'ValidationException',
					];
				}

				return $result;
			}
		);

		$codec = $this->createMock(TranslationCsvCodec::class);
		$codec->method('unflattenFromCsv')->willReturnCallback(static fn (array $row): array => $row);

		$service = new ImportService(
			new ImportServiceStores(
				$this->createMock(SchemaMapper::class),
				$objectService,
				$this->createMock(AuditRecorderInterface::class),
				$this->createMock(ObjectWriterInterface::class),
				$this->createMock(ImportedHistoryWriterInterface::class)
			),
			new ImportServiceCodecs($codec, $this->createMock(MappingEngine::class)),
			new ImportServiceRuntime($this->createMock(ContainerInterface::class), new NotifyPushBatch(), $this->createMock(LoggerInterface::class)),
			$this->createMock(IGroupManager::class)
		);

		try {
			$summary = $service->importFromCsv(request: new ImportRequest(filePath: $tmpFile, scope: new ImportScope(register: $register, schema: $schema)));
		} finally {
			@unlink($tmpFile);
		}

		return reset($summary);
	}//end importRows()

	/**
	 * Ten valid rows create ten objects and report no errors.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-csv-import-with-valid-data
	 *
	 * @return void
	 */
	public function testValidRowsAreAllCreated(): void {
		$rows = [];
		for ($i = 1; $i <= 10; $i++) {
			$rows[] = ['Person '.$i, 'p'.$i.'@test.nl'];
		}

		$summary = $this->importRows(rows: $rows);

		$this->assertSame(10, $summary['found']);
		$this->assertCount(10, $summary['created']);
		$this->assertSame([], $summary['errors']);
	}//end testValidRowsAreAllCreated()

	/**
	 * Three refused rows out of ten are collected as errors while the other seven are created.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-import-with-validation-errors-on-some-rows
	 *
	 * @return void
	 */
	public function testRefusedRowsAreCollectedAndTheRestImported(): void {
		$rows = [];
		for ($i = 1; $i <= 10; $i++) {
			$email = 'p'.$i.'@test.nl';
			if ($i % 4 === 0 || $i === 3) {
				$email = 'not-an-email';
			}

			$rows[] = ['Person '.$i, $email];
		}

		$summary = $this->importRows(rows: $rows);

		$this->assertSame(10, $summary['found']);
		$this->assertCount(7, $summary['created']);
		$this->assertCount(3, $summary['errors']);
		$this->assertSame('email is not valid', $summary['errors'][0]['error']);
		$this->assertSame('Person 3', $summary['errors'][0]['object']['name']);
	}//end testRefusedRowsAreCollectedAndTheRestImported()
}//end class
