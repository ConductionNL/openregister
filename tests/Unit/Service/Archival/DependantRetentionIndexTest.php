<?php

/**
 * Tests for the index of schemas whose destruction date reads a date off another record.
 *
 * Pins which schemas enter the index (archive enabled, a relation-based
 * derivation, a named relation and property), how the referenced schema is read
 * off a `$ref` (plain or in `items`), which dependants a source schema has
 * (by id, uuid or slug; an undeclared `$ref` matches every source), the watched
 * properties without duplicates, and that the schemas are read only once.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\DependantRetentionIndex;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for DependantRetentionIndex.
 */
class DependantRetentionIndexTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemaMapper;

	private ArchiveActionDateCalculator&MockObject $calculator;

	protected function setUp(): void {
		parent::setUp();
		$this->schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$this->calculator   = $this->createMock(ArchiveActionDateCalculator::class);
		$this->calculator->method('isRelationMethod')->willReturnCallback(
			static fn (string $method): bool => $method === 'relation'
		);
	}

	private function index(array $schemas): DependantRetentionIndex {
		$this->schemaMapper->method('findAllWithArchiveKey')->willReturn($schemas);
		return new DependantRetentionIndex($this->schemaMapper, $this->calculator);
	}

	private function source(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setUuid('uuid-' . $id);
		$schema->setSlug($slug);
		return $schema;
	}

	private function dependant(int $id, array $archive, array $properties): Schema {
		$schema = $this->source($id, 'dep-' . $id);
		$schema->setArchive($archive);
		$schema->setProperties($properties);
		return $schema;
	}

	private function archive(string $relation = 'zaak', string $property = 'closedAt'): array {
		return ['enabled' => true, 'afleidingswijze' => 'relation', 'sourceRelation' => $relation, 'sourceRelationProperty' => $property];
	}

	public function testADependantIsFoundThroughItsRelationsRefByIdUuidOrSlug(): void {
		$dependant = $this->dependant(10, $this->archive(), ['zaak' => ['$ref' => '#/components/schemas/case-file']]);
		$index     = $this->index([$dependant]);

		$expected = [['schema' => $dependant, 'relation' => 'zaak', 'property' => 'closedAt']];

		$this->assertSame($expected, $index->dependantsOf($this->source(1, 'case-file')));
		$this->assertSame([], $index->dependantsOf($this->source(2, 'other')));

		$byId = $this->dependant(11, $this->archive(), ['zaak' => ['$ref' => 'schemas/5']]);
		$byIdMapper = $this->createMock(SchemaMapperInterface::class);
		$byIdMapper->method('findAllWithArchiveKey')->willReturn([$byId]);
		$byIdIndex = new DependantRetentionIndex($byIdMapper, $this->calculator);
		$this->assertCount(1, $byIdIndex->dependantsOf($this->source(5, 'x')));
	}

	public function testTheRefIsReadFromItemsAndATrailingSlashIsIgnored(): void {
		$dependant = $this->dependant(10, $this->archive(), ['zaak' => ['items' => ['$ref' => '/schemas/case-file/']]]);

		$this->assertCount(1, $this->index([$dependant])->dependantsOf($this->source(1, 'case-file')));
	}

	public function testARelationWithoutADeclaredRefDependsOnEverySourceSchema(): void {
		$noRef    = $this->dependant(10, $this->archive(), ['zaak' => ['type' => 'object']]);
		$blankRef = $this->dependant(11, $this->archive(), ['zaak' => ['$ref' => '  ']]);
		$notArray = $this->dependant(12, $this->archive(), ['zaak' => 'string']);

		$dependants = $this->index([$noRef, $blankRef, $notArray])->dependantsOf($this->source(99, 'anything'));

		$this->assertCount(3, $dependants);
	}

	public function testSchemasThatDoNotFollowARelationAreLeftOut(): void {
		$properties = ['zaak' => ['$ref' => 'case-file']];
		$schemas    = [
			$this->dependant(1, ['enabled' => false] + $this->archive(), $properties),
			$this->dependant(2, ['afleidingswijze' => 'fixed'] + $this->archive(), $properties),
			$this->dependant(3, ['sourceRelation' => ''] + $this->archive(), $properties),
			$this->dependant(4, ['sourceRelationProperty' => 5] + $this->archive(), $properties),
			$this->dependant(5, ['sourceRelation' => null] + $this->archive(), $properties),
		];

		$this->assertSame([], $this->index($schemas)->dependantsOf($this->source(1, 'case-file')));
	}

	public function testWatchedPropertiesAreListedOnceEach(): void {
		$properties = ['zaak' => ['$ref' => 'case-file']];
		$schemas    = [
			$this->dependant(1, $this->archive('zaak', 'closedAt'), $properties),
			$this->dependant(2, $this->archive('zaak', 'closedAt'), $properties),
			$this->dependant(3, $this->archive('zaak', 'endDate'), $properties),
		];

		$this->assertSame(['closedAt', 'endDate'], $this->index($schemas)->watchedPropertiesOf($this->source(1, 'case-file')));
	}

	public function testTheSchemasAreReadOnlyOncePerIndex(): void {
		$this->schemaMapper->expects($this->once())->method('findAllWithArchiveKey')
			->with('sourceRelation', false)->willReturn([]);
		$index = new DependantRetentionIndex($this->schemaMapper, $this->calculator);

		$index->dependantsOf($this->source(1, 'a'));
		$index->watchedPropertiesOf($this->source(2, 'b'));
	}
}
