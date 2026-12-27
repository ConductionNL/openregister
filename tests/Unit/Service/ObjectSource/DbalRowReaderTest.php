<?php

/**
 * Tests for the reads of the database object source.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\Dbal\ReadOnlyQueryGuard;
use OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectRef;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use OCA\OpenRegister\Service\ObjectSource\DbalRowReader;
use OCA\OpenRegister\Service\ObjectSource\DbalSelectStatements;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConfig;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConnector;
use OCA\OpenRegister\Service\ObjectSource\DbalTarget;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Reads answer rows, count their outcome on the breaker and fail as a sanitized 502, on in-memory SQLite.
 */
final class DbalRowReaderTest extends TestCase {

	/**
	 * The in-memory database.
	 *
	 * @var Connection
	 */
	private Connection $connection;

	/**
	 * The breaker the connector counts on.
	 *
	 * @var DependencyBreakerInterface&MockObject
	 */
	private DependencyBreakerInterface&MockObject $breakers;

	/**
	 * The read-only scope a query-backed read runs in.
	 *
	 * @var ReadOnlyReadScope&MockObject
	 */
	private ReadOnlyReadScope&MockObject $readScope;

	/**
	 * Create the table and a connector that opened this connection under breaker key source:7.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
		$this->connection->executeStatement('CREATE TABLE people (id INTEGER PRIMARY KEY, name TEXT)');
		$this->connection->executeStatement("INSERT INTO people (id, name) VALUES (1, 'A'), (2, 'B'), (3, 'C')");

		$this->breakers = $this->createMock(DependencyBreakerInterface::class);
		$this->breakers->method('sourceKey')->willReturn('source:7');
		$this->readScope = $this->createMock(ReadOnlyReadScope::class);
	}//end setUp()

	/**
	 * The reader under test, with a connector that opened the in-memory connection.
	 *
	 * @return DbalRowReader
	 */
	private function reader(): DbalRowReader {
		$factory = $this->createMock(DbalConnectionFactory::class);
		$factory->method('getConnection')->willReturn($this->connection);

		$connector = new DbalSourceConnector(connectionFactory: $factory, breakers: $this->breakers);
		$source    = new Source();
		$source->setId(7);
		$connector->connect(source: $source);

		$config = new DbalSourceConfig();
		return new DbalRowReader(
			selects: new DbalSelectStatements(config: $config, queryGuard: new ReadOnlyQueryGuard()),
			connector: $connector,
			config: $config,
			readScope: $this->readScope,
			logger: new NullLogger()
		);
	}//end reader()

	/**
	 * A target on a table (or query-backed definition) of the in-memory database.
	 *
	 * @param array<string, mixed> $config The config block.
	 * @param string|null          $id     The object id, if any.
	 *
	 * @return DbalTarget
	 */
	private function target(array $config = ['table' => 'people', 'idColumn' => 'id'], ?string $id = null): DbalTarget {
		$ref = new DbalObjectRef(register: new Register(), schema: new Schema(), config: $config, id: $id);
		return new DbalTarget(connection: $this->connection, ref: $ref, columns: ['id', 'name']);
	}//end target()

	/**
	 * Find, list and count answer the table's rows, and each successful read counts as a success.
	 *
	 * @return void
	 */
	public function testReadsAnswerRowsAndCountSuccess(): void {
		$this->breakers->expects($this->exactly(4))->method('recordSuccess')->with('source:7');
		$this->breakers->expects($this->never())->method('recordFailure');
		$this->readScope->expects($this->never())->method('run');

		$reader = $this->reader();

		$this->assertSame('B', $reader->findRow(target: $this->target(id: '2'))['name']);
		$this->assertFalse($reader->findRow(target: $this->target(id: '9')));
		$this->assertSame(['A', 'B'], array_column($reader->listRows(target: $this->target(), query: ['limit' => 2]), 'name'));
		$this->assertSame(3, $reader->countRows(target: $this->target(), query: []));
	}//end testReadsAnswerRowsAndCountSuccess()

	/**
	 * A failing read counts as a failure and surfaces as a sanitized 502.
	 *
	 * @return void
	 */
	public function testFailedReadCountsAFailureAndAnswers502(): void {
		$this->breakers->expects($this->once())->method('recordFailure')->with('source:7');
		$this->breakers->expects($this->never())->method('recordSuccess');

		$target = $this->target(config: ['table' => 'missing_table', 'idColumn' => 'id']);

		try {
			$this->reader()->countRows(target: $target, query: []);
			$this->fail('A failing read was not refused.');
		} catch (DbalObjectSourceException $e) {
			$this->assertSame(502, $e->getStatusCode());
			$this->assertStringNotContainsString('missing_table', $e->getMessage());
		}
	}//end testFailedReadCountsAFailureAndAnswers502()

	/**
	 * A query-backed schema's read runs inside the read-only scope; a table read does not.
	 *
	 * @return void
	 */
	public function testQueryBackedReadRunsInTheReadOnlyScope(): void {
		$this->readScope->expects($this->once())->method('run')
			->with($this->connection, $this->anything())
			->willReturnCallback(static fn (Connection $connection, callable $read): mixed => $read());

		$config = ['query' => 'SELECT id, name FROM people', 'idColumn' => 'id'];
		$this->assertSame(3, $this->reader()->countRows(target: $this->target(config: $config), query: []));

		$this->assertSame('plain', $this->reader()->readThrough(target: $this->target(), read: static fn (): string => 'plain'));
	}//end testQueryBackedReadRunsInTheReadOnlyScope()
}//end class
