<?php

/**
 * Scenario tests for the data-import-export duplicate and error-summary requirements.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ImportOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ImportRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ImportScope;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Service\MigrationPack\PassThroughL10nTrait;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Asserts the Then of the unchanged-duplicate and zero-error import scenarios.
 */
class ImportServiceDuplicateScenariosTest extends TestCase {
	use PassThroughL10nTrait;

	/** @var ObjectService&MockObject */
	private ObjectService $objectService;

	private ImportService $service;

	protected function setUp(): void {
		$schemaMapper        = $this->createMock(SchemaMapper::class);
		$this->objectService = $this->createMock(ObjectService::class);

		$codec = $this->createMock(\OCA\OpenRegister\Service\Translation\TranslationCsvCodec::class);
		$codec->method('unflattenFromCsv')->willReturnCallback(static fn (array $row) => $row);

		$this->service = new ImportService(
			new \OCA\OpenRegister\Service\Import\ImportServiceStores($schemaMapper, $this->objectService, $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface::class), $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface::class), $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ImportedHistoryWriterInterface::class)),
			new \OCA\OpenRegister\Service\Import\ImportServiceCodecs($codec, new \OCA\OpenRegister\Service\MigrationPack\MappingEngine($this->passThroughL10n())),
			new \OCA\OpenRegister\Service\Import\ImportServiceRuntime($this->createMock(\Psr\Container\ContainerInterface::class), new \OCA\OpenRegister\Listener\NotifyPushBatch(), $this->createMock(LoggerInterface::class)),
			$this->createMock(IGroupManager::class)
		);
	}//end setUp()

	/**
	 * Run a two-row CSV import against a stubbed save outcome.
	 *
	 * @param array<string, array<int, mixed>> $outcome     The saveObjects() result.
	 * @param string                           $csv         The CSV file content.
	 * @param ImportOptions|null               $options     The import options, defaults when null.
	 * @param array|null                       $batch       Receives the objects handed to saveObjects().
	 * @param object|null                      $saveOptions Receives the options handed to saveObjects().
	 *
	 * @return array<string, mixed> The first sheet's summary.
	 */
	private function importTwoRows(array $outcome, string $csv="name\nJohn\nJane\n", ?ImportOptions $options=null, ?array &$batch=null, ?object &$saveOptions=null): array {
		$file = tempnam(sys_get_temp_dir(), 'dup_import_');
		file_put_contents($file, $csv);

		$register = new Register();
		$register->setTitle('TestRegister');
		$this->setId(entity: $register, id: 1);

		$schema = new Schema();
		$schema->setTitle('TestSchema');
		$schema->setSlug('test-schema');
		$schema->setProperties(['name' => ['type' => 'string']]);
		$this->setId(entity: $schema, id: 2);

		$this->objectService->method('saveObjects')->willReturnCallback(
			static function (array $objects, $options) use ($outcome, &$batch, &$saveOptions): array {
				$batch       = $objects;
				$saveOptions = $options;
				return $outcome;
			}
		);

		try {
			$result = $this->service->importFromCsv(
				request: new ImportRequest(
					filePath: $file,
					scope: new ImportScope(register: $register, schema: $schema),
					options: ($options ?? new ImportOptions()),
				),
			);
		} finally {
			@unlink($file);
		}

		return reset($result);
	}//end importTwoRows()

	/**
	 * Set the id of an entity without a database.
	 *
	 * @param object $entity The entity.
	 * @param int    $id     The id.
	 *
	 * @return void
	 */
	private function setId(object $entity, int $id): void {
		$prop = (new ReflectionClass($entity))->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($entity, $id);
	}//end setId()

	/**
	 * Rows identical to what is stored are counted unchanged and neither created nor updated.
	 *
	 * @return void
	 */
	public function testIdenticalRowsAreCountedUnchangedAndNotWritten(): void {
		$sheet = $this->importTwoRows(
			outcome: [
				'saved'     => [],
				'updated'   => [],
				'unchanged' => [
					['@self' => ['id' => 'uuid-1']],
					['@self' => ['id' => 'uuid-2']],
				],
			]
		);

		$this->assertSame(2, $sheet['found']);
		$this->assertCount(2, $sheet['unchanged']);
		$this->assertSame([], $sheet['created']);
		$this->assertSame([], $sheet['updated']);
	}//end testIdenticalRowsAreCountedUnchangedAndNotWritten()

	/**
	 * A run where every row passes ends with an empty errors array and no error report link.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-import-with-zero-errors
	 */
	public function testARunWithoutFailuresHasNoErrorsAndNoErrorReportUrl(): void {
		$sheet = $this->importTwoRows(
			outcome: [
				'saved'     => [
					['@self' => ['id' => 'uuid-1'], 'name' => 'John'],
					['@self' => ['id' => 'uuid-2'], 'name' => 'Jane'],
				],
				'updated'   => [],
				'unchanged' => [],
			]
		);

		$this->assertSame([], $sheet['errors']);
		$this->assertArrayNotHasKey('errorReportUrl', $sheet);
		$this->assertCount(2, $sheet['created']);
	}//end testARunWithoutFailuresHasNoErrorsAndNoErrorReportUrl()

	/**
	 * Rows whose id matches a stored object are updated, the rest are created, and the summary says so.
	 *
	 * @return void
	 */
	public function testRowsWithAMatchingIdAreUpdatedAndTheRestCreated(): void {
		$batch = null;
		$sheet = $this->importTwoRows(
			outcome: [
				'saved'     => [['@self' => ['id' => 'new-1']], ['@self' => ['id' => 'new-2']]],
				'updated'   => [['@self' => ['id' => 'uuid-existing']]],
				'unchanged' => [],
			],
			csv: "id,name\nuuid-existing,John\n,Jane\n,Joan\n",
			batch: $batch
		);

		$this->assertSame('uuid-existing', $batch[0]['id']);
		$this->assertArrayNotHasKey('id', array_filter($batch[1] ?? [], static fn ($v) => $v !== null && $v !== ''));
		$this->assertCount(2, $sheet['created']);
		$this->assertCount(1, $sheet['updated']);
		$this->assertSame(3, $sheet['found']);
	}//end testRowsWithAMatchingIdAreUpdatedAndTheRestCreated()

	/**
	 * Validation is off unless asked for, so the bulk save skips schema validation.
	 *
	 * @return void
	 */
	public function testSchemaValidationIsOffByDefault(): void {
		$saveOptions = null;
		$this->importTwoRows(outcome: ['saved' => [], 'updated' => [], 'unchanged' => []], saveOptions: $saveOptions);

		$this->assertFalse($saveOptions->validation);
	}//end testSchemaValidationIsOffByDefault()

	/**
	 * Asking for validation reaches the bulk save, and the failed rows are not part of the created ones.
	 *
	 * @return void
	 */
	public function testRequestedValidationReachesTheBulkSave(): void {
		$saveOptions = null;
		$sheet       = $this->importTwoRows(
			outcome: [
				'saved'     => [['@self' => ['id' => 'uuid-1']]],
				'updated'   => [],
				'unchanged' => [],
				'invalid'   => [['error' => 'Required property titel is missing']],
			],
			options: new ImportOptions(validation: true),
			saveOptions: $saveOptions
		);

		$this->assertTrue($saveOptions->validation);
		$this->assertCount(1, $sheet['created']);
	}//end testRequestedValidationReachesTheBulkSave()

	/**
	 * With validation on, a row the schema refuses is listed in `errors` with its row number and
	 * message, while the valid row is still created (partial success).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function testRefusedRowIsReportedWithItsRowAndTheValidRowStillCreated(): void {
		$sheet = $this->importTwoRows(
			outcome: [
				'saved'     => [['@self' => ['id' => 'uuid-1']]],
				'updated'   => [],
				'unchanged' => [],
				'invalid'   => [['object' => ['name' => 'Jane'], 'error' => 'Required property titel is missing']],
			],
			options: new ImportOptions(validation: true)
		);

		$this->assertCount(1, $sheet['created']);
		$this->assertCount(1, $sheet['errors']);
		$this->assertSame(3, $sheet['errors'][0]['row']);
		$this->assertStringContainsString('Required property titel is missing', json_encode($sheet['errors'][0]));
	}//end testRefusedRowIsReportedWithItsRowAndTheValidRowStillCreated()
}//end class
