<?php

/**
 * Object read and save helpers that only their callers reached, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\PinnedTable;
use OCA\OpenRegister\Service\Object\RelationTables;
use OCA\OpenRegister\Service\Object\SavedScopeIds;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch;
use OCA\OpenRegister\Service\Object\SaveObject\RelationScanRun;
use OCA\OpenRegister\Service\Object\SaveObject\RevealRelations;
use OCA\OpenRegister\Service\ObjectSource\TablesReadScope;
use OCA\OpenRegister\Service\Observability\DatabaseHealthMetricsProvider;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * RevealRelations::explicitProperties, RelationScanLevel::withholds, ObjectSlugBatch::fold,
 * RelationTables::sourceOf/schemaOf, DatabaseHealthMetricsProvider::isHealthy, TablesReadScope::sourceId
 * and SavedScopeIds::logContext.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class ObjectReadHelpersDirectTest extends TestCase {
	private function revealing(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'notes'    => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']],
			'salary'   => ['type' => 'number', 'authorization' => ['reveal' => 'explicit', 'read' => ['hr']]],
			'title'    => ['type' => 'string'],
			'open'     => ['type' => 'string', 'authorization' => ['reveal' => 'always']],
			'odd'      => 'not a definition',
			'badRules' => ['type' => 'string', 'authorization' => 'explicit'],
		]);
		return $schema;
	}

	public function testExplicitPropertiesNamesOnlyTheExplicitlyRevealedOnes(): void {
		$this->assertSame(['notes', 'salary'], RevealRelations::explicitProperties($this->revealing()));
		$this->assertSame([], RevealRelations::explicitProperties(null));
		$this->assertSame([], RevealRelations::explicitProperties(new Schema()));
	}

	public function testATopLevelScanWithholdsOnlyExplicitlyRevealedKeys(): void {
		$scan = new RelationScanRun('', $this->revealing());

		$this->assertTrue($scan->withholds('notes'));
		$this->assertTrue($scan->withholds('salary'));
		$this->assertFalse($scan->withholds('title'));
		$this->assertFalse($scan->withholds('unknown'));
	}

	public function testANestedScanOrAScanWithoutSchemaWithholdsNothing(): void {
		$this->assertFalse((new RelationScanRun('contact.', $this->revealing()))->withholds('notes'));
		$this->assertFalse((new RelationScanRun('', null))->withholds('notes'));
	}

	public function testFoldComparesSlugsTrimmedAndCaseless(): void {
		// fold() reads nothing the constructor sets up, so the batch is built without its handler.
		$batch = (new \ReflectionClass(ObjectSlugBatch::class))->newInstanceWithoutConstructor();

		$this->assertSame('zaak-1', $batch->fold('  Zaak-1 '));
		$this->assertSame('éénmalig', $batch->fold('ÉÉNMALIG'));
		$this->assertSame('', $batch->fold('   '));
	}

	private function tables(?Schema $found, ?\Exception $failure = null, ?LoggerInterface $logger = null): RelationTables {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		if ($failure !== null) {
			$schemas->method('find')->willThrowException($failure);
		} else {
			$schemas->method('find')->with(7, [], false, false)->willReturn($found);
		}

		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		return new RelationTables($catalog, $logger ?? new NullLogger());
	}

	public function testSchemaOfLoadsANumericIdAcrossTenantsAndRights(): void {
		$schema = new Schema();

		$this->assertSame($schema, $this->tables($schema)->schemaOf('7'));
		$this->assertSame($schema, $this->tables($schema)->schemaOf(7));
	}

	public function testSchemaOfDoesNotLookUpAnIdThatIsNoNumber(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$tables = new RelationTables($catalog, new NullLogger());

		$this->assertNull($tables->schemaOf('zaak'));
		$this->assertNull($tables->schemaOf(null));
		$this->assertNull($tables->schemaOf(''));
	}

	public function testSchemaOfLogsAFailedLookupAndAnswersNone(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			$this->stringContains('Could not load a schema to resolve relation labels'),
			$this->callback(static fn (array $context): bool => $context['schemaId'] === '7')
		);

		$this->assertNull($this->tables(null, new RuntimeException('gone'), $logger)->schemaOf('7'));
	}

	public function testSourceOfPrefersThePinnedSchemaOverALookup(): void {
		$object = new ObjectEntity();
		$object->setSchema('7');
		$object->setRelations(['owner' => 'u-1']);
		$pinned = new PinnedTable();
		$pinned->schema = new Schema();
		$looked = new Schema();

		$fromPin = $this->tables($looked)->sourceOf($object, $pinned);
		$this->assertSame($pinned->schema, $fromPin->schema);
		$this->assertSame(['owner' => 'u-1'], $fromPin->relations);

		$fromLookup = $this->tables($looked)->sourceOf($object, new PinnedTable());
		$this->assertSame($looked, $fromLookup->schema);

		$bare = new ObjectEntity();
		$this->assertSame([], $this->tables($looked)->sourceOf($bare, new PinnedTable())->relations);
	}

	/**
	 * @param list<string> $moments
	 */
	private function health(array $moments, ?\Throwable $failure = null, ?LoggerInterface $logger = null): DatabaseHealthMetricsProvider {
		$result = $this->createMock(IResult::class);
		$db = $this->createMock(IDBConnection::class);
		if ($failure !== null) {
			$db->method('executeQuery')->willThrowException($failure);
		} else {
			$db->expects($this->once())->method('executeQuery')->with('SELECT 1')->willReturn($result);
			$result->expects($this->once())->method('closeCursor');
		}

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnOnConsecutiveCalls(...array_map(static fn (string $m): DateTime => new DateTime($m), $moments));
		return new DatabaseHealthMetricsProvider($db, $time, $logger ?? new NullLogger());
	}

	public function testAQuickRoundTripIsHealthy(): void {
		$this->assertTrue($this->health(['2027-01-01 10:00:00.000000', '2027-01-01 10:00:00.250000'])->isHealthy());
	}

	public function testARoundTripOfExactlyTheLimitIsStillHealthy(): void {
		$this->assertTrue($this->health(['2027-01-01 10:00:00.000000', '2027-01-01 10:00:05.000000'])->isHealthy());
	}

	public function testASlowRoundTripIsUnhealthyAndLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[Observability] database round-trip took 5500 ms');

		$this->assertFalse($this->health(['2027-01-01 10:00:00.000000', '2027-01-01 10:00:05.500000'], null, $logger)->isHealthy());
	}

	public function testAFailedRoundTripIsUnhealthyAndLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[Observability] database round-trip failed: connection refused');

		$this->assertFalse($this->health(['2027-01-01 10:00:00.000000'], new RuntimeException('connection refused'), $logger)->isHealthy());
	}

	public function testATablesScopeReadsItsViewOrElseItsTable(): void {
		$scope = new TablesReadScope(12, 'anna');

		$this->assertSame(12, $scope->sourceId());
		$this->assertSame(34, $scope->withView(34)->sourceId());
		$this->assertSame(12, $scope->withView(0)->sourceId());
		$this->assertSame(1, $scope->withView(1)->sourceId());
	}

	public function testSavedScopeIdsLogAsRegisterAndSchema(): void {
		$this->assertSame(['registerId' => 3, 'schemaId' => 7], (new SavedScopeIds(3, 7))->logContext());
		$this->assertSame(['registerId' => null, 'schemaId' => null], (new SavedScopeIds(null, null))->logContext());
	}
}
