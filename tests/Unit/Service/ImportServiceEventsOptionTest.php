<?php

/**
 * A bulk import saves with lifecycle events disabled unless the request asks for them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ImportOptions;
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
use OCA\OpenRegister\Tests\Unit\Service\MigrationPack\PassThroughL10nTrait;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Tests for the events option of a bulk import.
 */
#[CoversClass(ImportService::class)]
class ImportServiceEventsOptionTest extends TestCase {
	use PassThroughL10nTrait;

	/**
	 * Run a two-row CSV import and return the options the bulk save received.
	 *
	 * @param ImportOptions $options The import options.
	 *
	 * @return object The options handed to saveObjects().
	 */
	private function saveOptionsOf(ImportOptions $options): object {
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$received      = null;
		$objectService->method('saveObjects')->willReturnCallback(
			static function (array $objects, $saveOptions) use (&$received): array {
				$received = $saveOptions;
				return ['saved' => [], 'updated' => [], 'unchanged' => []];
			}
		);

		$codec = $this->createMock(originalClassName: TranslationCsvCodec::class);
		$codec->method('unflattenFromCsv')->willReturnCallback(static fn (array $row) => $row);

		$stores = new ImportServiceStores(
			schemaMapper: $this->createMock(originalClassName: SchemaMapper::class),
			objectService: $objectService,
			auditTrailMapper: $this->createMock(originalClassName: AuditRecorderInterface::class),
			validator: $this->createMock(originalClassName: ObjectWriterInterface::class)
		);
		$runtime = new ImportServiceRuntime(
			container: $this->createMock(originalClassName: ContainerInterface::class),
			pushBatch: new NotifyPushBatch(),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$service = new ImportService(
			stores: $stores,
			codecs: new ImportServiceCodecs(translationCsvCodec: $codec, mappingEngine: new MappingEngine(l10n: $this->passThroughL10n())),
			runtime: $runtime,
			groupManager: $this->createMock(originalClassName: IGroupManager::class)
		);

		$register = new Register();
		$register->setTitle('TestRegister');
		$this->setId(entity: $register, id: 1);
		$schema = new Schema();
		$schema->setTitle('TestSchema');
		$schema->setSlug('test-schema');
		$schema->setProperties(['name' => ['type' => 'string']]);
		$this->setId(entity: $schema, id: 2);

		$file = tempnam(sys_get_temp_dir(), 'events_import_');
		file_put_contents($file, "name\nJohn\nJane\n");
		try {
			$service->importFromCsv(
				request: new ImportRequest(filePath: $file, scope: new ImportScope(register: $register, schema: $schema), options: $options),
			);
		} finally {
			@unlink($file);
		}

		return $received;
	}//end saveOptionsOf()

	/**
	 * Set the id of an entity without a database.
	 *
	 * @param object $entity The entity.
	 * @param int    $id     The id.
	 *
	 * @return void
	 */
	private function setId(object $entity, int $id): void {
		$property = (new ReflectionClass($entity))->getProperty('id');
		$property->setAccessible(true);
		$property->setValue($entity, $id);
	}//end setId()

	/**
	 * A bulk import skips lifecycle events unless asked, so the bulk save is told `events` is off.
	 *
	 * @return void
	 */
	public function testABulkImportSavesWithLifecycleEventsOffByDefault(): void {
		self::assertFalse(condition: $this->saveOptionsOf(options: new ImportOptions())->events);
	}//end testABulkImportSavesWithLifecycleEventsOffByDefault()

	/**
	 * Asking for events reaches the bulk save, so the default is a choice and not a constant.
	 *
	 * @return void
	 */
	public function testRequestedEventsReachTheBulkSave(): void {
		self::assertTrue(condition: $this->saveOptionsOf(options: new ImportOptions(events: true))->events);
	}//end testRequestedEventsReachTheBulkSave()
}//end class
