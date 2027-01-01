<?php

/**
 * Unit tests for RecordCategoryWrite: setting one record's own category.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\EventRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\MagicTableResaveInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Service\Archival\RecordCategoryStores;
use OCA\OpenRegister\Service\Archival\RecordCategoryWrite;
use OCA\OpenRegister\Service\Archival\RecordWithSchemaReader;
use OCA\OpenRegister\Service\RecordUpdate;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers the accepted write, a missing record and a schema without an override property.
 */
class RecordCategoryWriteTest extends TestCase {

	/**
	 * The record's data before the write.
	 */
	private const BEFORE = ['title' => 'Besluit', 'category' => '1.1'];

	/**
	 * A record with its own category, in a schema that lets it set one.
	 *
	 * @param array<string, mixed> $archive The schema's archive settings.
	 *
	 * @return array{0: ObjectEntity, 1: Schema}
	 */
	private function record(array $archive): array {
		$object = new ObjectEntity();
		$object->setUuid('rec-1');
		$object->setSchema('5');
		$object->setObject(self::BEFORE);

		$schema = new Schema();
		$schema->setId(5);
		$schema->setArchive($archive);

		return [$object, $schema];
	}//end record()

	/**
	 * A writer over the given record, or over no record when null.
	 *
	 * @param array{0: ObjectEntity, 1: Schema}|null $record    The record and its schema.
	 * @param RecordRetentionStampsInterface         $retention The stamps.
	 * @param EventRecorderInterface                 $audit     The audit recorder.
	 * @param MagicTableResaveInterface              $store     The store.
	 *
	 * @return RecordCategoryWrite
	 */
	private function writer(?array $record, RecordRetentionStampsInterface $retention, EventRecorderInterface $audit, MagicTableResaveInterface $store): RecordCategoryWrite {
		$reader  = $this->createMock(ObjectReaderInterface::class);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		if ($record === null) {
			$reader->method('find')->willThrowException(new RuntimeException('gone'));
		} else {
			$reader->method('find')->willReturn($record[0]);
			$schemas->method('find')->willReturn($record[1]);
		}

		return new RecordCategoryWrite(
			objects: new RecordCategoryStores(records: new RecordWithSchemaReader(reader: $reader, schemaMapper: $schemas), store: $store),
			retention: $retention,
			auditMapper: $audit
		);
	}//end writer()

	public function testAnAcceptedWriteStoresTheNewCategoryAndRecordsTheOldOne(): void {
		$record    = $this->record(['enabled' => true, 'classificationProperty' => 'category']);
		$retention = $this->createMock(RecordRetentionStampsInterface::class);
		$retention->expects($this->once())->method('applyClassification')->willReturnCallback(
			function (RecordUpdate $update): ObjectEntity {
				$this->assertSame(['id' => 'rec-1'] + self::BEFORE, $update->previousData);
				$this->assertSame('2.3', $update->object->getObject()['category']);
				$update->object->setRetention(['classification' => '2.3']);
				return $update->object;
			}
		);
		$store = $this->createMock(MagicTableResaveInterface::class);
		$store->expects($this->once())->method('update')->willReturnArgument(0);
		$context = null;
		$audit   = $this->createMock(EventRecorderInterface::class);
		$audit->expects($this->once())->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event) use (&$context) {
				$context = $event->context;
				return $this->createMock(AuditTrail::class);
			}
		);

		$answer = $this->writer($record, $retention, $audit, $store)->set(id: 'rec-1', category: '2.3', reason: 'wrong list');

		$this->assertSame(200, $answer->status);
		$this->assertSame('2.3', $answer->data['classification']);
		$this->assertSame(['from' => '1.1', 'to' => '2.3', 'reason' => 'wrong list'], $context);
	}

	public function testAMissingRecordIsNotFound(): void {
		$answer = $this->writer(
			null,
			$this->createMock(RecordRetentionStampsInterface::class),
			$this->createMock(EventRecorderInterface::class),
			$this->createMock(MagicTableResaveInterface::class)
		)->set(id: 'nope', category: '2.3', reason: 'r');

		$this->assertSame(404, $answer->status);
	}

	public function testASchemaWithoutAnOverridePropertyRefusesAndStoresNothing(): void {
		$store = $this->createMock(MagicTableResaveInterface::class);
		$store->expects($this->never())->method('update');

		$answer = $this->writer(
			$this->record(['enabled' => true]),
			$this->createMock(RecordRetentionStampsInterface::class),
			$this->createMock(EventRecorderInterface::class),
			$store
		)->set(id: 'rec-1', category: '2.3', reason: 'r');

		$this->assertSame(409, $answer->status);
	}
}//end class
