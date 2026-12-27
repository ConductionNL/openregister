<?php

/**
 * Unit tests for ManualEntityAuditWriter: an entity_create row for a new entry, a batch row always.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- fixtures named by their type.

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\ChunkTextMatcher;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue;
use OCA\OpenRegister\Files\Service\File\ManualEntityContext;
use OCA\OpenRegister\Files\Service\File\ManualEntityRecording;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Files\Service\File\ManualEntityAuditWriter;
use OCA\OpenRegister\Files\Service\File\ManualEntityResult;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\ManualEntityAuditWriter
 */
final class ManualEntityAuditWriterTest extends TestCase {
	private AuditTrailMapperInterface&MockObject $audit;
	private ManualEntityAuditWriter $writer;
	private array $rows = [];

	protected function setUp(): void {
		parent::setUp();
		$this->audit = $this->createMock(AuditTrailMapperInterface::class);
		$this->audit->method('insert')->willReturnCallback(
			function (AuditTrail $row): AuditTrail {
				$this->rows[] = $row;

				return $row;
			}
		);
		$this->writer = new ManualEntityAuditWriter(
			recording: new ManualEntityRecording(
				auditTrailMapper: $this->audit,
				rootFolder: $this->createMock(IRootFolder::class),
				db: $this->createMock(IDBConnection::class)
			)
		);
	}//end setUp()

	private function request(): ManualEntityRequest {
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('op1');

		return new ManualEntityRequest(fileId: 42, value: 'Jan Jansen', type: 'person', actor: $actor);
	}//end request()

	private static function outcome(bool $new): ManualEntityResult {
		$entity = new GdprEntity();
		$entity->setId(7);
		$entity->setCategory('personal_data');
		$relation = new EntityRelation();
		$relation->setId(11);

		return new ManualEntityResult(entity: $entity, entityWasNew: $new, relations: [$relation], matchesSkipped: 2);
	}//end result()

	public function testANewEntryWritesAnEntityCreateRowThenTheBatchRow(): void {
		$this->writer->write(request: $this->request(), result: self::outcome(new: true));

		self::assertCount(2, $this->rows);
		self::assertSame('entity_create', $this->rows[0]->getAction());
		self::assertSame(
			[
				'subjectType' => 'openregister_entities',
				'subjectId' => 7,
				'fields' => ['value' => 'Jan Jansen', 'type' => 'person', 'category' => 'personal_data'],
			],
			$this->rows[0]->getChanged()
		);
		self::assertSame('entity_relations_batch_create', $this->rows[1]->getAction());
		self::assertSame('op1', $this->rows[0]->getUser());
		self::assertNotEmpty($this->rows[0]->getUuid());
		self::assertNotSame($this->rows[0]->getUuid(), $this->rows[1]->getUuid());
	}//end testANewEntryWritesAnEntityCreateRowThenTheBatchRow()

	public function testAReusedEntryWritesOnlyTheBatchRowWithItsCounts(): void {
		$this->writer->write(request: $this->request(), result: self::outcome(new: false));

		self::assertCount(1, $this->rows);
		self::assertSame('entity_relations_batch_create', $this->rows[0]->getAction());
		self::assertSame(
			[
				'subjectType' => 'openregister_files',
				'subjectId' => 42,
				'fields' => [
					'value' => 'Jan Jansen',
					'type' => 'person',
					'fileId' => 42,
					'detectionMethod' => DetectionMethod::MANUAL,
					'matchCount' => 3,
					'matchesSkipped' => 2,
					'relationIds' => [11],
				],
			],
			$this->rows[0]->getChanged()
		);
	}//end testAReusedEntryWritesOnlyTheBatchRowWithItsCounts()
}//end class
