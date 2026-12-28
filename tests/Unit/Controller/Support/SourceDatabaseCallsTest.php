<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\SourceDatabaseCalls;
use OCA\OpenRegister\Controller\Support\SourcesDatabase;
use OCA\OpenRegister\Controller\Support\SourcesDatabaseReading;
use OCA\OpenRegister\Controller\Support\SourcesDomain;
use OCA\OpenRegister\Controller\Support\SourcesFetching;
use OCA\OpenRegister\Controller\Support\SourcesHarvesting;
use OCA\OpenRegister\Controller\Support\SourcesWriting;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\QueryPreviewException;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The calls on a database source and the status each failure maps to.
 */
class SourceDatabaseCallsTest extends TestCase {

	/** @var DbalConnectionsInterface&MockObject */
	private DbalConnectionsInterface $connections;

	/** @var DatabaseIntrospectionInterface&MockObject */
	private DatabaseIntrospectionInterface $introspection;

	/** @var QueryPreviewInterface&MockObject */
	private QueryPreviewInterface $preview;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->connections   = $this->createMock(DbalConnectionsInterface::class);
		$this->introspection = $this->createMock(DatabaseIntrospectionInterface::class);
		$this->preview       = $this->createMock(QueryPreviewInterface::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A reachable source that answers the trivial read succeeds.
	 *
	 * @return void
	 */
	public function testAConnectionThatAnswersSucceeds(): void {
		$connection = $this->connection();
		$connection->expects($this->once())->method('executeQuery')->with('SELECT 1');
		$this->connections->method('getConnection')->willReturn($connection);

		$response = $this->calls()->testConnection(source: new Source());

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true], $response->getData());
	}//end testAConnectionThatAnswersSucceeds()

	/**
	 * An unreachable source answers 503; one that errors on the read answers 502.
	 *
	 * @return void
	 */
	public function testAConnectionFailureMapsToItsStatus(): void {
		$this->connections->method('getConnection')->willThrowException(new DbalConnectionException('no route'));
		$response = $this->calls()->testConnection(source: new Source());
		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['error' => 'Could not connect to the database source'], $response->getData());

		$this->setUp();
		$connection = $this->connection();
		$connection->method('executeQuery')->willThrowException(new RuntimeException('secret dsn'));
		$this->connections->method('getConnection')->willReturn($connection);
		$response = $this->calls()->testConnection(source: new Source());
		$this->assertSame(502, $response->getStatus());
		$this->assertSame(['error' => 'The database source returned an error'], $response->getData());
	}//end testAConnectionFailureMapsToItsStatus()

	/**
	 * A preview answers the rows; a refused statement is a 400 naming the rule.
	 *
	 * @return void
	 */
	public function testAPreviewAnswersOrNamesTheRule(): void {
		$this->preview->method('preview')->willReturnCallback(static function (Source $source, string $query): array {
			if ($query === 'DELETE FROM x') {
				throw new InvalidArgumentException('Only SELECT statements may be previewed.');
			}

			return ['columns' => [['name' => 'id', 'type' => 'integer']], 'rows' => [['id' => 1]]];
		});

		$ok = $this->calls()->preview(source: new Source(), query: 'SELECT id FROM x');
		$this->assertSame(200, $ok->getStatus());
		$this->assertSame([['id' => 1]], $ok->getData()['rows']);

		$refused = $this->calls()->preview(source: new Source(), query: 'DELETE FROM x');
		$this->assertSame(400, $refused->getStatus());
		$this->assertSame(['error' => 'Only SELECT statements may be previewed.'], $refused->getData());
	}//end testAPreviewAnswersOrNamesTheRule()

	/**
	 * A query the database refuses answers 502 with the error class only, and is logged.
	 *
	 * @return void
	 */
	public function testAPreviewTheDatabaseRefusesCarriesOnlyTheErrorClass(): void {
		$this->preview->method('preview')->willThrowException(
			new QueryPreviewException(errorClass: 'SyntaxErrorException', previous: new RuntimeException('near "users_secret"'))
		);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('SyntaxErrorException'));

		$response = $this->calls()->preview(source: new Source(), query: 'SELECT');

		$this->assertSame(502, $response->getStatus());
		$this->assertSame(['error' => 'The database refused the query.', 'errorClass' => 'SyntaxErrorException'], $response->getData());
	}//end testAPreviewTheDatabaseRefusesCarriesOnlyTheErrorClass()

	/**
	 * A preview on an unreachable source answers 503.
	 *
	 * @return void
	 */
	public function testAPreviewOnAnUnreachableSourceIs503(): void {
		$this->preview->method('preview')->willThrowException(new DbalConnectionException('down'));

		$this->assertSame(503, $this->calls()->preview(source: new Source(), query: 'SELECT 1')->getStatus());
	}//end testAPreviewOnAnUnreachableSourceIs503()

	/**
	 * Introspection and the table list answer their summary.
	 *
	 * @return void
	 */
	public function testIntrospectionAndTablesAnswerTheirSummary(): void {
		$this->introspection->method('introspect')->willReturn(['register' => 7, 'schemas' => 3]);
		$this->introspection->method('listTables')->willReturn(['tables' => ['a'], 'views' => [], 'chosen' => []]);

		$this->assertSame(['register' => 7, 'schemas' => 3], $this->calls()->introspect(source: new Source())->getData());
		$this->assertSame(['tables' => ['a'], 'views' => [], 'chosen' => []], $this->calls()->tables(source: new Source())->getData());
	}//end testIntrospectionAndTablesAnswerTheirSummary()

	/**
	 * An unreachable source is 503; any other failure is a fixed 502 that never echoes the error.
	 *
	 * @return void
	 */
	public function testIntrospectionFailuresNeverEchoTheError(): void {
		$this->introspection->method('introspect')->willThrowException(new DbalConnectionException('down'));
		$this->introspection->method('listTables')->willThrowException(new RuntimeException('pgsql://user:pw@host'));
		$this->logger->expects($this->once())->method('error');

		$this->assertSame(503, $this->calls()->introspect(source: new Source())->getStatus());
		$tables = $this->calls()->tables(source: new Source());
		$this->assertSame(502, $tables->getStatus());
		$this->assertSame(['error' => 'Introspection failed'], $tables->getData());
	}//end testIntrospectionFailuresNeverEchoTheError()

	/**
	 * A connection whose platform's trivial read is `SELECT 1`.
	 *
	 * @return Connection&MockObject
	 */
	private function connection(): Connection {
		$platform = $this->createMock(AbstractPlatform::class);
		$platform->method('getDummySelectSQL')->willReturn('SELECT 1');
		$connection = $this->createMock(Connection::class);
		$connection->method('getDatabasePlatform')->willReturn($platform);
		return $connection;
	}//end connection()

	/**
	 * The calls under test.
	 *
	 * @return SourceDatabaseCalls
	 */
	private function calls(): SourceDatabaseCalls {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$domain = new SourcesDomain(
			harvesting: new SourcesHarvesting(
				fetching: new SourcesFetching(fetcherRegistry: $this->createMock(SourceFetcherLookupInterface::class), pipeline: $this->createMock(HarvestPipelineServiceInterface::class)),
				writing: new SourcesWriting()
			),
			database: new SourcesDatabase(
				reading: new SourcesDatabaseReading(connectionFactory: $this->connections, introspectionService: $this->introspection),
				queryPreview: $this->preview
			)
		);
		return new SourceDatabaseCalls(domain: $domain, l10n: $l10n, logger: $this->logger);
	}//end calls()
}//end class
