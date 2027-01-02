<?php

/**
 * Direct tests for DbalMetricReader, the aggregation path the DBAL provider delegates to.
 *
 * Builds the reader from the same collaborators the provider builds, so the
 * fall-back answers (unsupported metric, no source, a value field that is not
 * a column) and live answers are pinned on the reader itself.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions and DBAL fixtures.

use Doctrine\DBAL\DriverManager;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\ObjectSource\DbalAggregationShape;
use OCA\OpenRegister\Service\ObjectSource\DbalMetricRequest;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectRef;
use OCA\OpenRegister\Service\ObjectSource\DbalAggregator;
use OCA\OpenRegister\Service\ObjectSource\DbalMetricReader;
use OCA\OpenRegister\Service\ObjectSource\DbalReadGuards;
use OCA\OpenRegister\Service\ObjectSource\DbalRowReader;
use OCA\OpenRegister\Service\ObjectSource\DbalSelectStatements;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConfig;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConnector;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\DbalMetricReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalSourceConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalSourceConnector::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalSourceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalSelectStatements::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalRowReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalAggregation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalAggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalAggregationShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalAggregator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalColumnCriterion::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalFromClause::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalMetricRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalReadGuards::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class DbalMetricReaderTest extends TestCase {

	/**
	 * The SQLite file the facts table lives in.
	 *
	 * @var string
	 */
	private static string $dbPath;

	/**
	 * Build the facts table once for the class.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		self::$dbPath = sys_get_temp_dir() . '/or-dbal-metric-reader-' . getmypid() . '.sqlite';
		if (file_exists(self::$dbPath) === true) {
			unlink(self::$dbPath);
		}

		$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => self::$dbPath]);
		$connection->executeStatement('CREATE TABLE facts (id INTEGER PRIMARY KEY, status VARCHAR(16), amount INTEGER)');
		foreach ([[1, 'open', 10], [2, 'open', 20], [3, 'closed', 5]] as $row) {
			$connection->insert('facts', ['id' => $row[0], 'status' => $row[1], 'amount' => $row[2]]);
		}

		$connection->close();
	}//end setUpBeforeClass()

	/**
	 * Remove the database after the class.
	 *
	 * @return void
	 */
	public static function tearDownAfterClass(): void {
		if (file_exists(self::$dbPath) === true) {
			unlink(self::$dbPath);
		}
	}//end tearDownAfterClass()

	/**
	 * A sum grouped by a column is computed against the external table.
	 *
	 * @return void
	 */
	public function testAGroupedSumIsComputedLive(): void {
		$answer = $this->metrics(connects: true)->read(ref: $this->ref(), request: $this->request(metric: 'sum', field: 'amount', groupBy: ['field' => 'status']));

		$this->assertSame(['groups' => [['key' => 'closed', 'value' => 5.0], ['key' => 'open', 'value' => 30.0]]], $answer);
	}//end testAGroupedSumIsComputedLive()

	/**
	 * A filtered count is computed against the external table.
	 *
	 * @return void
	 */
	public function testAFilteredCountIsComputedLive(): void {
		$answer = $this->metrics(connects: true)->read(ref: $this->ref(), request: $this->request(metric: 'count', field: null, filter: ['status' => 'open']));

		$this->assertSame(['value' => 2], $answer);
	}//end testAFilteredCountIsComputedLive()

	/**
	 * A metric outside count/sum/avg/min/max answers null without connecting.
	 *
	 * @return void
	 */
	public function testAnUnsupportedMetricFallsBackWithoutConnecting(): void {
		$this->assertNull($this->metrics(connects: false)->read(ref: $this->ref(), request: $this->request(metric: 'median', field: 'amount')));
	}//end testAnUnsupportedMetricFallsBackWithoutConnecting()

	/**
	 * A value field that is not a column answers null before the external database is touched.
	 *
	 * @return void
	 */
	public function testAValueFieldThatIsNoColumnFallsBackWithoutConnecting(): void {
		$this->assertNull($this->metrics(connects: false)->read(ref: $this->ref(), request: $this->request(metric: 'sum', field: 'missing')));
	}//end testAValueFieldThatIsNoColumnFallsBackWithoutConnecting()

	/**
	 * A source that cannot be found answers null.
	 *
	 * @return void
	 */
	public function testAMissingSourceFallsBack(): void {
		$sourceMapper = $this->createMock(ConnectedSourcesInterface::class);
		$sourceMapper->method('forSystem')->willThrowException(new DoesNotExistException('no source'));
		$factory = $this->createMock(DbalConnectionFactory::class);
		$factory->expects($this->never())->method('getConnection');

		$this->assertNull(self::reader(sources: $sourceMapper, factory: $factory)->read(ref: $this->ref(), request: $this->request(metric: 'count', field: null)));
	}//end testAMissingSourceFallsBack()

	/**
	 * The reference to the facts table.
	 *
	 * @return DbalObjectRef
	 */
	private function ref(): DbalObjectRef {
		$schema = new Schema();
		$schema->setId(11);
		$schema->setSlug('facts');
		$schema->setProperties(['id' => ['type' => 'integer'], 'status' => ['type' => 'string'], 'amount' => ['type' => 'integer']]);
		$register = new Register();
		$register->setId(1);

		return new DbalObjectRef(register: $register, schema: $schema, config: ['sourceId' => '9', 'table' => 'facts', 'idColumn' => 'id']);
	}//end ref()

	/**
	 * A metric request.
	 *
	 * @param string                    $metric  The metric.
	 * @param string|null               $field   The value field.
	 * @param array<string, mixed>      $filter  The filter.
	 * @param array<string, mixed>|null $groupBy The groupBy spec.
	 *
	 * @return DbalMetricRequest
	 */
	private function request(string $metric, ?string $field, array $filter=[], ?array $groupBy=null): DbalMetricRequest {
		return new DbalMetricRequest(metric: $metric, field: $field, filter: $filter, shape: new DbalAggregationShape(groupBy: $groupBy, dateBucket: null));
	}//end request()

	/**
	 * The reader over the SQLite source.
	 *
	 * @param bool $connects Whether the test expects a connection to be opened.
	 *
	 * @return DbalMetricReader
	 */
	private function metrics(bool $connects): DbalMetricReader {
		$source = new Source();
		$source->setId(9);
		$source->setUuid('00000000-0000-0000-0000-000000000000');
		$source->setType('database');
		$source->setAuthConfig(['driver' => 'pdo_sqlite', 'path' => self::$dbPath]);

		$sourceMapper = $this->createMock(ConnectedSourcesInterface::class);
		$sourceMapper->method('forSystem')->willReturn($source);

		$factory = $this->createMock(DbalConnectionFactory::class);
		$factory->method('isDriverAvailable')->willReturn(true);
		if ($connects === false) {
			$factory->expects($this->never())->method('getConnection');
		}

		$factory->method('getConnection')->willReturnCallback(
			static fn () => DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => self::$dbPath])
		);

		return self::reader(sources: $sourceMapper, factory: $factory);
	}//end metrics()

	/**
	 * The reader built from its collaborators, as the provider builds it.
	 *
	 * @param ConnectedSourcesInterface $sources The source loader.
	 * @param DbalConnectionFactory     $factory The connection factory.
	 *
	 * @return DbalMetricReader
	 */
	private static function reader(ConnectedSourcesInterface $sources, DbalConnectionFactory $factory): DbalMetricReader {
		$guards    = new DbalReadGuards();
		$config    = new DbalSourceConfig();
		$connector = new DbalSourceConnector(connectionFactory: $factory, breakers: $guards->breakers);
		$selects   = new DbalSelectStatements(config: $config, queryGuard: $guards->queryGuard);
		$logger    = new NullLogger();

		return new DbalMetricReader(
			resolver: new DbalSourceResolver(sources: $sources, config: $config, logger: $logger),
			connector: $connector,
			selects: $selects,
			reader: new DbalRowReader(selects: $selects, connector: $connector, readScope: $guards->readScope, logger: $logger),
			aggregator: new DbalAggregator(logger: $logger)
		);
	}//end reader()
}//end class
