<?php

/**
 * Direct tests of ObjectRelationService::remove() and ::relationsFor().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Tests\Unit\Service\Relation\Support\ObjectRelationServices;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Relation\ObjectRelationService;
use OCA\OpenRegister\Service\Relation\ObjectRelationStores;
use OCA\OpenRegister\Service\Relation\RelationTypeResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Relation\ObjectRelationService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ObjectRelationStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\MigrationPack::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
class ObjectRelationServiceReadRemoveTest extends TestCase {

	/**
	 * The relation rows.
	 *
	 * @var ObjectRelationMapperInterface&MockObject
	 */
	private ObjectRelationMapperInterface&MockObject $mapper;

	/**
	 * The service over a mocked relation mapper.
	 *
	 * @return ObjectRelationService
	 */
	private function service(): ObjectRelationService {
		$this->mapper = $this->createMock(ObjectRelationMapperInterface::class);

		return ObjectRelationServices::make(
			stores: new ObjectRelationStores(
				mapper: $this->mapper,
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				relationTypes: new RelationTypeResolver()
			),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * A relation row between two objects.
	 *
	 * @param string $source The source uuid.
	 * @param string $target The target uuid.
	 *
	 * @return ObjectRelation
	 */
	private static function row(string $source, string $target): ObjectRelation {
		$row = new ObjectRelation();
		$row->setSourceUuid($source);
		$row->setTargetUuid($target);
		$row->setOrigin('split');
		$row->setKind('derived');

		return $row;
	}

	/**
	 * A relation that exists is deleted and the removal answers true.
	 *
	 * @return void
	 */
	public function testRemoveDeletesTheRow(): void {
		$service = $this->service();
		$row     = self::row(source: 'a', target: 'b');
		$this->mapper->method('findByUuid')->with('rel-1')->willReturn($row);
		$this->mapper->expects($this->once())->method('delete')->with($row);

		$this->assertTrue($service->remove(uuid: 'rel-1'));
	}

	/**
	 * A relation that cannot be found deletes nothing and answers false.
	 *
	 * @return void
	 */
	public function testRemovingAnUnknownRelationAnswersFalse(): void {
		$service = $this->service();
		$this->mapper->method('findByUuid')->willThrowException(new DoesNotExistException('gone'));
		$this->mapper->expects($this->never())->method('delete');

		$this->assertFalse($service->remove(uuid: 'rel-404'));
	}

	/**
	 * An object's relations: the rows it is the source of read outgoing, then the rows it is the target of read incoming.
	 *
	 * @return void
	 */
	public function testRelationsForReadsOutgoingThenIncoming(): void {
		$service = $this->service();
		$this->mapper->method('findBySource')->with('obj')->willReturn([self::row(source: 'obj', target: 'x')]);
		$this->mapper->method('findByTarget')->with('obj')->willReturn([self::row(source: 'y', target: 'obj'), self::row(source: 'z', target: 'obj')]);

		$rows = $service->relationsFor(objectUuid: 'obj');

		$this->assertSame(['x', 'obj', 'obj'], array_column($rows, 'targetUuid'));
		$this->assertSame(['obj', 'y', 'z'], array_column($rows, 'sourceUuid'));
		$this->assertSame(['split', 'split', 'split'], array_column(array_column($rows, 'relation'), 'origin'));
		$this->assertSame(['derived', 'derived', 'derived'], array_column(array_column($rows, 'relation'), 'kind'));
		$this->assertSame(['outgoing', 'incoming', 'incoming'], array_column(array_column($rows, 'relation'), 'direction'));
		$this->assertSame(['split from', 'referenced by', 'referenced by'], array_column(array_column($rows, 'relation'), 'displayLabel'));
	}

	/**
	 * No rows either way is an empty list.
	 *
	 * @return void
	 */
	public function testNoRelationsIsAnEmptyList(): void {
		$service = $this->service();
		$this->mapper->method('findBySource')->willReturn([]);
		$this->mapper->method('findByTarget')->willReturn([]);

		$this->assertSame([], $service->relationsFor(objectUuid: 'obj'));
	}
}
