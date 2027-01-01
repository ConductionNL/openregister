<?php

/**
 * LinkedRetentionConflictFinder at its edges: an empty list, a relation method without a relation,
 * a linked record whose schema is missing or unreadable, and a referencing field that holds an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\LegalHoldService;
use OCA\OpenRegister\Service\Archival\LinkedRetentionConflictFinder;
use OCA\OpenRegister\Service\Archival\ReferencingSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Archival\LinkedRetentionConflictFinder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ReferencingSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\LegalHoldService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class LinkedRetentionConflictFinderEdgesTest extends TestCase {

	private const CASE = '11111111-0000-4000-8000-000000000042';

	private ObjectReaderInterface&MockObject $objects;

	private SchemaMapperInterface&MockObject $schemas;

	private LinkedRetentionConflictFinder $finder;

	/**
	 * Records by uuid, for the batch reads.
	 *
	 * @var array<string, ObjectEntity>
	 */
	private array $records = [];

	/**
	 * Set up the finder over mapper doubles; the hold and relation-method rules are the real ones.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectReaderInterface::class);
		$this->objects->method('findStoredAcrossAllMagicTables')->willReturnCallback(
			fn (array $ids): array => array_values(array_filter(array_map(fn (string $id): ?ObjectEntity => ($this->records[$id] ?? null), $ids)))
		);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);

		$this->finder = new LinkedRetentionConflictFinder(
			objects: $this->objects,
			schemas: $this->schemas,
			holds: (new \ReflectionClass(LegalHoldService::class))->newInstanceWithoutConstructor(),
			dates: new ArchiveActionDateCalculator($this->createMock(ObjectReaderInterface::class), $this->createMock(LoggerInterface::class))
		);
	}//end setUp()

	/**
	 * A record, remembered for the batch reads.
	 *
	 * @param string               $uuid      Its uuid.
	 * @param array<string, mixed> $retention Its retention block.
	 * @param array<string, mixed> $relations What it points at.
	 * @param string               $schema    Its schema id.
	 * @param array<string, mixed> $data      Its data.
	 *
	 * @return ObjectEntity
	 */
	private function record(string $uuid, array $retention=[], array $relations=[], string $schema='20', array $data=[]): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setName('Record '.$uuid);
		$object->setSchema($schema);
		$object->setRetention($retention);
		$object->setRelations($relations);
		$object->setObject($data);
		$this->records[$uuid] = $object;

		return $object;
	}//end record()

	/**
	 * The case on the list: destroy on 2026-09-01.
	 *
	 * @param array<string, mixed> $relations What it points at.
	 *
	 * @return ObjectEntity
	 */
	private function case(array $relations=[]): ObjectEntity {
		return $this->record(uuid: self::CASE, retention: ['archiefnominatie' => 'vernietigen', 'archiefactiedatum' => '2026-09-01'], relations: $relations, schema: '10');
	}//end case()

	/**
	 * A referencing schema found through `zaak`.
	 *
	 * @param int                  $id      The schema id.
	 * @param array<string, mixed> $archive Its archive configuration.
	 *
	 * @return ReferencingSchema
	 */
	private static function referencing(int $id, array $archive=[]): ReferencingSchema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setArchive($archive);

		return new ReferencingSchema(registerId: 3, schema: $schema, fieldName: 'zaak');
	}//end referencing()

	/**
	 * An empty list asks nothing and finds nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyListAsksNothing(): void {
		$this->objects->expects($this->never())->method('findByRelationBatchIn');
		$this->objects->expects($this->never())->method('findStoredAcrossAllMagicTables');

		$this->assertSame([], $this->finder->forList(entries: [], referencing: [self::referencing(id: 14)]));
	}//end testAnEmptyListAsksNothing()

	/**
	 * A relation derivation method without the relation it follows does not make the link a derived date.
	 *
	 * @return void
	 */
	public function testARelationMethodWithoutItsRelationDerivesNothing(): void {
		$sub = $this->record(
			uuid: 'sub-1',
			retention: ['archiefnominatie' => 'vernietigen', 'archiefactiedatum' => '2026-09-01'],
			relations: ['hoofdzaak' => self::CASE],
			schema: '15',
			data: ['zaak' => self::CASE, 'hoofdzaak' => self::CASE]
		);
		$this->objects->method('findByRelationBatchIn')->willReturn([$sub]);

		foreach ([[], ['sourceRelation' => ''], ['sourceRelation' => ['hoofdzaak']]] as $relation) {
			$found = $this->finder->forList(
				entries: [$this->case()],
				referencing: [self::referencing(id: 15, archive: ['afleidingswijze' => 'hoofdzaak'] + $relation)]
			);

			$this->assertSame([], $found[self::CASE]['conflicts'], 'sourceRelation '.json_encode($relation));
		}
	}//end testARelationMethodWithoutItsRelationDerivesNothing()

	/**
	 * A linked record without a schema is judged on its dates alone, and no schema is looked up.
	 *
	 * @return void
	 */
	public function testALinkWithoutASchemaIsJudgedOnItsDates(): void {
		$this->record(uuid: 'doc-1', retention: ['archiefnominatie' => 'vernietigen', 'archiefactiedatum' => '2030-01-01'], schema: '');
		$this->schemas->expects($this->never())->method('find');

		$found = $this->finder->forList(entries: [$this->case(relations: ['docs' => ['doc-1']])], referencing: []);

		$this->assertSame([LinkedRetentionConflictFinder::KEPT_LONGER], array_column($found[self::CASE]['conflicts'], 'kind'));
	}//end testALinkWithoutASchemaIsJudgedOnItsDates()

	/**
	 * A linked record whose schema cannot be read is judged on its dates, and the schema is asked for once.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaIsAskedOnceAndJudgedOnDates(): void {
		$this->record(uuid: 'doc-1', retention: ['archiefnominatie' => 'vernietigen', 'archiefactiedatum' => '2030-01-01'], schema: '33');
		$this->record(uuid: 'doc-2', retention: ['archiefnominatie' => 'vernietigen', 'archiefactiedatum' => '2020-01-01'], schema: '33');
		$this->schemas->expects($this->once())->method('find')->with('33', [], false, false)
			->willThrowException(new RuntimeException('schema 33 is gone'));

		$found = $this->finder->forList(entries: [$this->case(relations: ['docs' => ['doc-1', 'doc-2']])], referencing: []);

		$this->assertSame(
			[[LinkedRetentionConflictFinder::KEPT_LONGER, 'doc-1']],
			array_map(static fn (array $conflict): array => [$conflict['kind'], $conflict['uuid']], $found[self::CASE]['conflicts'])
		);
	}//end testAnUnreadableSchemaIsAskedOnceAndJudgedOnDates()

	/**
	 * A referencing field that holds an object names the entry by its `uuid` or, failing that, its `id`.
	 *
	 * @return void
	 */
	public function testAFieldHoldingAnObjectIsMatchedByUuidOrId(): void {
		$byUuid = $this->record(uuid: 'B-1', retention: ['archiefnominatie' => 'bewaren'], schema: '14', data: ['zaak' => ['uuid' => self::CASE, 'title' => 'Zaak']]);
		$byId = $this->record(uuid: 'B-2', retention: ['archiefnominatie' => 'bewaren'], schema: '14', data: ['zaak' => [['id' => self::CASE]]]);
		$neither = $this->record(uuid: 'B-3', retention: ['archiefnominatie' => 'bewaren'], schema: '14', data: ['zaak' => [['title' => self::CASE]]]);
		$this->objects->method('findByRelationBatchIn')->willReturn([$byUuid, $byId, $neither]);

		$found = $this->finder->forList(entries: [$this->case()], referencing: [self::referencing(id: 14)]);

		$this->assertSame(['B-1', 'B-2'], array_column($found[self::CASE]['conflicts'], 'uuid'));
	}//end testAFieldHoldingAnObjectIsMatchedByUuidOrId()
}//end class
