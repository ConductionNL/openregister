<?php

/**
 * Unit tests for RelationRowReader: how a stored relation row is rendered for the object page.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Relation\ObjectRelationStores;
use OCA\OpenRegister\Service\Relation\RelationRowReader;
use OCA\OpenRegister\Service\Relation\RelationTypeResolver;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A row without a vocabulary type renders from what it stored, with a label per origin when it stored none;
 * outgoing rows come before incoming ones, and a schema that cannot be read never breaks the listing.
 */
class RelationRowReaderTest extends TestCase {

	/** @var ObjectRelationMapperInterface&MockObject */
	private ObjectRelationMapperInterface $mapper;

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	private RelationRowReader $reader;

	protected function setUp(): void {
		parent::setUp();

		$this->mapper  = $this->createMock(ObjectRelationMapperInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->reader  = new RelationRowReader(
			stores: new ObjectRelationStores(mapper: $this->mapper, schemaMapper: $this->schemas, relationTypes: new RelationTypeResolver()),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	public function testARowWithoutALabelGetsTheLabelOfItsOrigin(): void {
		$expected = [
			ObjectRelation::ORIGIN_SPLIT => 'split from',
			ObjectRelation::ORIGIN_DERIVE => 'part of',
			ObjectRelation::ORIGIN_PROSE => 'mentions',
			ObjectRelation::ORIGIN_MANUAL => 'related to',
		];

		foreach ($expected as $origin => $label) {
			$rendered = $this->reader->render(row: $this->row(origin: $origin), direction: RelationTypeResolver::DIRECTION_OUTGOING);

			$this->assertSame($label, $rendered['relation']['label'], $origin);
			$this->assertSame($origin, $rendered['relation']['origin']);
			$this->assertSame(ObjectRelation::KIND_OBJECT, $rendered['relation']['kind']);
			$this->assertSame(RelationTypeResolver::DIRECTION_OUTGOING, $rendered['relation']['direction']);
		}
	}//end testARowWithoutALabelGetsTheLabelOfItsOrigin()

	public function testAStoredLabelWinsAndABlankOneDoesNot(): void {
		$labelled = $this->row(origin: ObjectRelation::ORIGIN_MANUAL, label: 'heeft betrekking op');
		$blank    = $this->row(origin: ObjectRelation::ORIGIN_SPLIT, label: '   ');

		$this->assertSame('heeft betrekking op', $this->reader->render(row: $labelled, direction: 'outgoing')['relation']['label']);
		$this->assertSame('split from', $this->reader->render(row: $blank, direction: 'outgoing')['relation']['label']);
	}//end testAStoredLabelWinsAndABlankOneDoesNot()

	public function testATypeWhoseSchemaCannotBeReadFallsBackToTheStoredRow(): void {
		$row = $this->row(origin: ObjectRelation::ORIGIN_MANUAL, label: 'stored');
		$row->setRelationType('isPartOf');
		$row->setSourceSchema(12);
		$this->schemas->expects($this->once())->method('find')->willThrowException(new RuntimeException('gone'));

		$relation = $this->reader->render(row: $row, direction: 'outgoing')['relation'];

		$this->assertSame('stored', $relation['label']);
		$this->assertSame('isPartOf', $relation['type']);
	}//end testATypeWhoseSchemaCannotBeReadFallsBackToTheStoredRow()

	public function testOutgoingRowsComeBeforeIncomingOnes(): void {
		$this->mapper->method('findBySource')->with('obj-1')->willReturn([$this->row(origin: ObjectRelation::ORIGIN_SPLIT)]);
		$this->mapper->method('findByTarget')->with('obj-1')->willReturn(
			[$this->row(origin: ObjectRelation::ORIGIN_DERIVE), $this->row(origin: ObjectRelation::ORIGIN_PROSE)]
		);

		$rows = $this->reader->relationsFor(objectUuid: 'obj-1');

		$this->assertSame(
			[
				['outgoing', 'split'],
				['incoming', 'derive'],
				['incoming', 'prose'],
			],
			array_map(static fn (array $row): array => [$row['relation']['direction'], $row['relation']['origin']], $rows)
		);
	}//end testOutgoingRowsComeBeforeIncomingOnes()

	public function testNoSchemaOrAnUnreadableOneMeansNoDeclaration(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertNull($this->reader->declarationFor(schemaId: null, property: 'parent'));
		$this->assertNull($this->reader->declarationFor(schemaId: 5, property: 'parent'));
	}//end testNoSchemaOrAnUnreadableOneMeansNoDeclaration()

	/**
	 * A stored relation row.
	 *
	 * @param string      $origin The row's origin.
	 * @param string|null $label  Its stored label.
	 *
	 * @return ObjectRelation
	 */
	private function row(string $origin, ?string $label = null): ObjectRelation {
		$row = new ObjectRelation();
		$row->setSourceUuid('obj-1');
		$row->setOrigin($origin);
		$row->setLabel($label);

		return $row;
	}//end row()
}//end class
