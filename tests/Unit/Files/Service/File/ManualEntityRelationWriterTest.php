<?php

/**
 * Unit tests for ManualEntityRelationWriter: the catalogue entry and one relation per new occurrence.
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
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Files\Service\File\ManualEntityRelationWriter;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityVocabulary;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\ManualEntityRelationWriter
 */
final class ManualEntityRelationWriterTest extends TestCase {
	private GdprEntityMapperInterface&MockObject $entities;
	private EntityRelationMapperInterface&MockObject $relations;

	protected function setUp(): void {
		parent::setUp();
		$this->entities  = $this->createMock(GdprEntityMapperInterface::class);
		$this->relations = $this->createMock(EntityRelationMapperInterface::class);
	}//end setUp()

	private function writer(?PersonCapacity $capacity=null): ManualEntityRelationWriter {
		return new ManualEntityRelationWriter(
			catalogue: new ManualEntityCatalogue(
				gdprEntityMapper: $this->entities,
				entityRelationMapper: $this->relations,
				chunkMapper: $this->createMock(ChunkSourceReaderInterface::class),
				matcher: $this->createMock(ChunkTextMatcher::class)
			),
			context: new ManualEntityContext(logger: $this->createMock(LoggerInterface::class), personCapacity: $capacity)
		);
	}//end writer()

	private function request(string $type=EntityVocabulary::ENTITY_TYPE_PERSON): ManualEntityRequest {
		return new ManualEntityRequest(fileId: 42, value: 'Jan Jansen', type: $type, actor: $this->createMock(IUser::class));
	}//end request()

	private static function entity(int $id, string $type=EntityVocabulary::ENTITY_TYPE_PERSON): GdprEntity {
		$entity = new GdprEntity();
		$entity->setId($id);
		$entity->setValue('Jan Jansen');
		$entity->setType($type);

		return $entity;
	}//end entity()

	private static function match(int $start): array {
		return ['chunkId' => 3, 'positionStart' => $start, 'positionEnd' => $start + 10, 'context' => 'met Jan Jansen'];
	}//end match()

	public function testAnExistingEntryIsReusedAndOnlyNewPositionsAreInserted(): void {
		$existing = self::entity(id: 7);
		$this->entities->method('findOneInOrganisation')->with('Jan Jansen', EntityVocabulary::ENTITY_TYPE_PERSON, 'org-1')->willReturn($existing);
		$this->entities->expects(self::never())->method('insert');
		$this->relations->method('existsForFileAtPosition')->willReturnCallback(
			static fn (int $fileId, EntityMention $mention): bool => $fileId === 42 && $mention->positionStart === 0
		);
		$inserted = [new EntityRelation()];
		$this->relations->expects(self::once())->method('insertBatch')->with(
			self::callback(
				static function (array $rows): bool {
					self::assertCount(1, $rows);
					self::assertSame(7, $rows[0]['entityId']);
					self::assertSame(42, $rows[0]['fileId']);
					self::assertSame(3, $rows[0]['chunkId']);
					self::assertSame(20, $rows[0]['positionStart']);
					self::assertSame(30, $rows[0]['positionEnd']);
					self::assertSame('met Jan Jansen', $rows[0]['context']);
					self::assertSame(DetectionMethod::MANUAL, $rows[0]['detectionMethod']);
					self::assertSame('anonymisable', $rows[0]['role']);
					self::assertSame(1.0, $rows[0]['confidence']);
					self::assertFalse($rows[0]['anonymized']);
					self::assertFalse($rows[0]['skipAnonymization']);
					self::assertInstanceOf(\DateTime::class, $rows[0]['createdAt']);

					return true;
				}
			)
		)->willReturn($inserted);

		$result = $this->writer()->write(request: $this->request(), matches: [self::match(0), self::match(20)], organisation: 'org-1');

		self::assertSame($existing, $result->entity);
		self::assertFalse($result->entityWasNew);
		self::assertSame($inserted, $result->relations);
		self::assertSame(1, $result->matchesSkipped);
	}//end testAnExistingEntryIsReusedAndOnlyNewPositionsAreInserted()

	public function testAMissingEntryIsCreatedWithItsCategoryAndOrganisation(): void {
		$this->entities->method('findOneInOrganisation')->willReturn(null);
		$this->entities->expects(self::once())->method('insert')->willReturnCallback(
			static function (GdprEntity $entity): GdprEntity {
				self::assertSame('Jan Jansen', $entity->getValue());
				self::assertSame(EntityVocabulary::ENTITY_TYPE_EMAIL, $entity->getType());
				self::assertSame(EntityCategory::forType(type: EntityVocabulary::ENTITY_TYPE_EMAIL), $entity->getCategory());
				self::assertSame('org-2', $entity->getOrganisation());
				self::assertNotEmpty($entity->getUuid());
				$entity->setId(9);

				return $entity;
			}
		);
		$this->relations->method('insertBatch')->willReturn([]);

		$result = $this->writer()->write(request: $this->request(type: EntityVocabulary::ENTITY_TYPE_EMAIL), matches: [], organisation: 'org-2');

		self::assertTrue($result->entityWasNew);
		self::assertSame(9, $result->entity->getId());
		self::assertSame(0, $result->matchesSkipped);
	}//end testAMissingEntryIsCreatedWithItsCategoryAndOrganisation()

	public function testAPersonGetsTheCapacitySuggestionOnEachRow(): void {
		$this->entities->method('findOneInOrganisation')->willReturn(self::entity(id: 7));
		$this->relations->method('existsForFileAtPosition')->willReturn(false);
		$capacity = $this->createMock(PersonCapacity::class);
		$capacity->expects(self::once())->method('forBatch')->willReturn(
			static fn (string $value, string $context): array => ['capacity' => $value.'|'.$context]
		);
		$this->relations->expects(self::once())->method('insertBatch')->with(
			self::callback(static fn (array $rows): bool => $rows[0]['capacity'] === 'Jan Jansen|met Jan Jansen')
		)->willReturn([]);

		$this->writer(capacity: $capacity)->write(request: $this->request(), matches: [self::match(0)], organisation: null);
	}//end testAPersonGetsTheCapacitySuggestionOnEachRow()

	public function testANonPersonGetsNoCapacitySuggestion(): void {
		$this->entities->method('findOneInOrganisation')->willReturn(self::entity(id: 7, type: EntityVocabulary::ENTITY_TYPE_EMAIL));
		$this->relations->method('existsForFileAtPosition')->willReturn(false);
		$capacity = $this->createMock(PersonCapacity::class);
		$capacity->expects(self::never())->method('forBatch');
		$this->relations->method('insertBatch')->with(
			self::callback(static fn (array $rows): bool => array_key_exists('capacity', $rows[0]) === false)
		)->willReturn([]);

		$this->writer(capacity: $capacity)->write(
			request: $this->request(type: EntityVocabulary::ENTITY_TYPE_EMAIL),
			matches: [self::match(0)],
			organisation: null
		);
	}//end testANonPersonGetsNoCapacitySuggestion()
}//end class
