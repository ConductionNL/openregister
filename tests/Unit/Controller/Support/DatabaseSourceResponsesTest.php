<?php

/**
 * DatabaseSourceResponses: each database failure answers its fixed status and sentence.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use OCA\OpenRegister\Controller\Support\DatabaseSourceResponses;
use OCA\OpenRegister\Controller\Support\SourcesDatabase;
use OCA\OpenRegister\Controller\Support\SourcesDatabaseReading;
use OCA\OpenRegister\Controller\Support\SourcesDomain;
use OCA\OpenRegister\Controller\Support\SourcesFetching;
use OCA\OpenRegister\Controller\Support\SourcesHarvesting;
use OCA\OpenRegister\Controller\Support\SourcesWriting;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionServiceInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactoryInterface;
use OCA\OpenRegister\Service\Dbal\QueryPreviewException;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\DatabaseSourceResponses::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesDatabase::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesDatabaseReading::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesFetching::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesHarvesting::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesWriting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\QueryPreviewException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\DbalConnectionException::class)]
class DatabaseSourceResponsesTest extends TestCase {

	/** @var DbalConnectionFactoryInterface&MockObject */
	private DbalConnectionFactoryInterface $connections;

	/** @var DatabaseIntrospectionServiceInterface&MockObject */
	private DatabaseIntrospectionServiceInterface $introspection;

	/** @var QueryPreviewInterface&MockObject */
	private QueryPreviewInterface $preview;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var DatabaseSourceResponses The class under test. */
	private DatabaseSourceResponses $responses;

	protected function setUp(): void {
		$this->connections   = $this->createMock(DbalConnectionFactoryInterface::class);
		$this->introspection = $this->createMock(DatabaseIntrospectionServiceInterface::class);
		$this->preview       = $this->createMock(QueryPreviewInterface::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$domain = new SourcesDomain(
			harvesting: new SourcesHarvesting(
				fetching: new SourcesFetching(
					fetcherRegistry: $this->createMock(SourceFetcherLookupInterface::class),
					pipeline: $this->createMock(HarvestPipelineServiceInterface::class)
				),
				writing: new SourcesWriting(sourceService: null, flows: null)
			),
			database: new SourcesDatabase(
				reading: new SourcesDatabaseReading(
					connectionFactory: $this->connections,
					introspectionService: $this->introspection
				),
				queryPreview: $this->preview
			)
		);

		$this->responses = new DatabaseSourceResponses(domain: $domain, l10n: $l10n, logger: $this->logger);
	}

	public function testConnectionAnswersSuccessWhenTheProbeRuns(): void {
		$platform = $this->createMock(AbstractPlatform::class);
		$platform->method('getDummySelectSQL')->willReturn('SELECT 1');
		$connection = $this->createMock(Connection::class);
		$connection->method('getDatabasePlatform')->willReturn($platform);
		$connection->expects($this->once())->method('executeQuery')->with('SELECT 1');
		$this->connections->method('getConnection')->willReturn($connection);

		$response = $this->responses->testConnection(new Source());

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true], $response->getData());
	}

	public function testConnectionAnswers503WhenTheSourceIsUnreachable(): void {
		$this->connections->method('getConnection')->willThrowException(new DbalConnectionException('secret dsn'));

		$response = $this->responses->testConnection(new Source());

		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['error' => 'Could not connect to the database source'], $response->getData());
	}

	public function testConnectionAnswers502WhenTheProbeFails(): void {
		$platform = $this->createMock(AbstractPlatform::class);
		$platform->method('getDummySelectSQL')->willReturn('SELECT 1');
		$connection = $this->createMock(Connection::class);
		$connection->method('getDatabasePlatform')->willReturn($platform);
		$connection->method('executeQuery')->willThrowException(new RuntimeException('password=hunter2'));
		$this->connections->method('getConnection')->willReturn($connection);

		$response = $this->responses->testConnection(new Source());

		$this->assertSame(502, $response->getStatus());
		$this->assertSame(['error' => 'The database source returned an error'], $response->getData());
	}

	public function testQueryPreviewReturnsThePreview(): void {
		$this->preview->method('preview')->with($this->anything(), 'SELECT a FROM t')->willReturn(['columns' => [], 'rows' => []]);

		$response = $this->responses->queryPreview(new Source(), 'SELECT a FROM t');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['columns' => [], 'rows' => []], $response->getData());
	}

	public function testQueryPreviewAnswers400ForARefusedStatement(): void {
		$this->preview->method('preview')->willThrowException(new \InvalidArgumentException('Only SELECT is allowed'));

		$response = $this->responses->queryPreview(new Source(), 'DROP TABLE t');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Only SELECT is allowed'], $response->getData());
	}

	public function testQueryPreviewAnswers503WhenTheSourceIsUnreachable(): void {
		$this->preview->method('preview')->willThrowException(new DbalConnectionException('down'));

		$response = $this->responses->queryPreview(new Source(), 'SELECT 1');

		$this->assertSame(503, $response->getStatus());
	}

	public function testQueryPreviewLogsAndAnswers502WithTheErrorClassOnly(): void {
		$this->preview->method('preview')->willThrowException(new QueryPreviewException(
			errorClass: 'SyntaxError',
			previous: new RuntimeException('near "FROM"')
		));
		$this->logger->expects($this->once())->method('warning');

		$response = $this->responses->queryPreview(new Source(), 'SELECT FROM');

		$this->assertSame(502, $response->getStatus());
		$this->assertSame(['error' => 'The database refused the query.', 'errorClass' => 'SyntaxError'], $response->getData());
	}

	public function testIntrospectReturnsTheSummary(): void {
		$this->introspection->method('introspect')->willReturn(['tables' => 2]);

		$response = $this->responses->introspect(new Source());

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['tables' => 2], $response->getData());
	}

	public function testIntrospectAnswers503WhenUnreachableAndLogsAFixed502ForOtherFailures(): void {
		$this->introspection->method('introspect')->willReturnOnConsecutiveCalls(
			$this->throwException(new DbalConnectionException('down')),
			$this->throwException(new RuntimeException('dsn=pgsql://u:p@h'))
		);
		$this->logger->expects($this->once())->method('error');

		$this->assertSame(503, $this->responses->introspect(new Source())->getStatus());

		$failed = $this->responses->introspect(new Source());
		$this->assertSame(502, $failed->getStatus());
		$this->assertSame(['error' => 'Introspection failed'], $failed->getData());
	}

	public function testTablesReturnsTheNamesAndMapsFailures(): void {
		$this->introspection->method('listTables')->willReturnOnConsecutiveCalls(
			['tables' => ['a'], 'views' => [], 'chosen' => []],
			$this->throwException(new DbalConnectionException('down')),
			$this->throwException(new RuntimeException('boom'))
		);

		$this->assertSame(['tables' => ['a'], 'views' => [], 'chosen' => []], $this->responses->tables(new Source())->getData());
		$this->assertSame(503, $this->responses->tables(new Source())->getStatus());
		$this->assertSame(502, $this->responses->tables(new Source())->getStatus());
	}
}
