<?php

/**
 * SourceDatabaseActions answers each database-source action with the status the sources API documents.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\SourceDatabaseActions;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\QueryPreviewException;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for SourceDatabaseActions.
 */
class SourceDatabaseActionsTest extends SourceActionsTestCase {

	/**
	 * The actions over the given domain mocks, logging to the given logger.
	 *
	 * @param array<string, object>  $parts  Domain mocks by role.
	 * @param LoggerInterface|null   $logger The logger, or a mock nobody checks.
	 *
	 * @return SourceDatabaseActions
	 */
	private function actions(array $parts, ?LoggerInterface $logger = null): SourceDatabaseActions {
		return new SourceDatabaseActions(
			domain: $this->domain($parts),
			platform: $this->platform(),
			session: new ControllerSession(
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class),
				logger: $logger ?? $this->createMock(LoggerInterface::class)
			)
		);
	}//end actions()

	/**
	 * A reachable database answers the dummy select with success.
	 *
	 * @return void
	 */
	public function testTestRunsTheDummySelect(): void {
		$platform = $this->createMock(AbstractPlatform::class);
		$platform->method('getDummySelectSQL')->willReturn('SELECT 1');
		$connection = $this->createMock(Connection::class);
		$connection->method('getDatabasePlatform')->willReturn($platform);
		$connection->expects($this->once())->method('executeQuery')->with('SELECT 1');
		$connections = $this->createMock(DbalConnectionsInterface::class);
		$connections->method('getConnection')->willReturn($connection);

		$response = $this->actions(['connections' => $connections])->test(source: new Source());

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true], $response->getData());
	}//end testTestRunsTheDummySelect()

	/**
	 * No connection answers 503; a database error on the select answers 502.
	 *
	 * @return void
	 */
	public function testTestFailsClosed(): void {
		$unreachable = $this->createMock(DbalConnectionsInterface::class);
		$unreachable->method('getConnection')->willThrowException(new DbalConnectionException('no driver'));
		$response = $this->actions(['connections' => $unreachable])->test(source: new Source());
		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['error' => 'Could not connect to the database source'], $response->getData());

		$connection = $this->createMock(Connection::class);
		$connection->method('getDatabasePlatform')->willThrowException(new RuntimeException('down'));
		$erroring = $this->createMock(DbalConnectionsInterface::class);
		$erroring->method('getConnection')->willReturn($connection);
		$response = $this->actions(['connections' => $erroring])->test(source: new Source());
		$this->assertSame(502, $response->getStatus());
		$this->assertSame(['error' => 'The database source returned an error'], $response->getData());
	}//end testTestFailsClosed()

	/**
	 * The preview returns the service's rows and maps each refusal to its status.
	 *
	 * @return void
	 */
	public function testPreviewMapsEachOutcome(): void {
		$source  = new Source();
		$preview = $this->createMock(QueryPreviewInterface::class);
		$preview->method('preview')->willReturnCallback(
			static function (Source $given, string $query): array {
				return match ($query) {
					'bad' => throw new InvalidArgumentException('Only SELECT is allowed'),
					'off' => throw new DbalConnectionException('no route'),
					'refused' => throw new QueryPreviewException(errorClass: 'syntax'),
					default => ['rows' => [['id' => 1]]],
				};
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('syntax'));
		$actions = $this->actions(['preview' => $preview], $logger);

		$ok = $actions->preview(source: $source, query: 'SELECT id FROM t');
		$this->assertSame(200, $ok->getStatus());
		$this->assertSame(['rows' => [['id' => 1]]], $ok->getData());

		$this->assertSame([400, ['error' => 'Only SELECT is allowed']], $this->outcome($actions->preview(source: $source, query: 'bad')));
		$this->assertSame([503, ['error' => 'Could not connect to the database source']], $this->outcome($actions->preview(source: $source, query: 'off')));
		$this->assertSame(
			[502, ['error' => 'The database refused the query.', 'errorClass' => 'syntax']],
			$this->outcome($actions->preview(source: $source, query: 'refused'))
		);
	}//end testPreviewMapsEachOutcome()

	/**
	 * Introspection and the table list return the service's answer, 503 without a connection and a logged 502 otherwise.
	 *
	 * @return void
	 */
	public function testIntrospectionAndTablesMapEachOutcome(): void {
		$working = $this->createMock(DatabaseIntrospectionInterface::class);
		$working->method('introspect')->willReturn(['tables' => 2]);
		$working->method('listTables')->willReturn(['a', 'b']);
		$actions = $this->actions(['introspection' => $working]);
		$this->assertSame([200, ['tables' => 2]], $this->outcome($actions->introspect(source: new Source())));
		$this->assertSame([200, ['a', 'b']], $this->outcome($actions->tables(source: new Source())));

		$offline = $this->createMock(DatabaseIntrospectionInterface::class);
		$offline->method('introspect')->willThrowException(new DbalConnectionException('no route'));
		$offline->method('listTables')->willThrowException(new DbalConnectionException('no route'));
		$actions = $this->actions(['introspection' => $offline]);
		$this->assertSame([503, ['error' => 'Could not connect to the database source']], $this->outcome($actions->introspect(source: new Source())));
		$this->assertSame([503, ['error' => 'Could not connect to the database source']], $this->outcome($actions->tables(source: new Source())));

		$broken = $this->createMock(DatabaseIntrospectionInterface::class);
		$broken->method('introspect')->willThrowException(new RuntimeException('bad catalog'));
		$broken->method('listTables')->willThrowException(new RuntimeException('bad catalog'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('error')->with($this->stringContains('bad catalog'));
		$actions = $this->actions(['introspection' => $broken], $logger);
		$this->assertSame([502, ['error' => 'Introspection failed']], $this->outcome($actions->introspect(source: new Source())));
		$this->assertSame([502, ['error' => 'Introspection failed']], $this->outcome($actions->tables(source: new Source())));
	}//end testIntrospectionAndTablesMapEachOutcome()

	/**
	 * A response's status and data, for one-line comparisons.
	 *
	 * @param \OCP\AppFramework\Http\JSONResponse $response The response.
	 *
	 * @return array{0: int, 1: mixed}
	 */
	private function outcome(\OCP\AppFramework\Http\JSONResponse $response): array {
		return [$response->getStatus(), $response->getData()];
	}//end outcome()
}//end class
