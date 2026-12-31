<?php

/**
 * The receiving instance lists remote object grants by asking each origin.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\RemoteSharedObjects;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\RemoteSharedObjects::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
class RemoteSharedObjectsTest extends TestCase {

	private const UUID = '0b6f6f4e-6d1a-4c55-9f43-2f3a1c9b7e10';

	/**
	 * A connection whose query answers the given share_external rows.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 */
	private function db(array $rows): IDBConnection {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);

		$query = $this->createMock(IQueryBuilder::class);
		$query->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'setMaxResults'] as $fluent) {
			$query->method($fluent)->willReturnSelf();
		}

		$query->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);

		return $db;
	}

	private function row(string $name = '/' . self::UUID): array {
		return ['id' => 7, 'remote' => 'https://nc-a.example/', 'share_token' => 'tok', 'name' => $name, 'owner' => 'alice'];
	}

	private function clients(?IResponse $response, ?array &$seen = null): IClientService {
		$client = $this->createMock(IClient::class);
		if ($response === null) {
			$client->method('get')->willThrowException(new RuntimeException('unreachable'));
		} else {
			$client->method('get')->willReturnCallback(
				function (string $url, array $options) use ($response, &$seen): IResponse {
					$seen = [$url, $options];
					return $response;
				}
			);
		}

		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		return $clients;
	}

	private function response(int $status, string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);

		return $response;
	}

	public function testEachObjectIsAskedOfItsOriginWithTheShareToken(): void {
		$body = json_encode(['object' => ['id' => self::UUID, '@self' => ['name' => 'Nota']], 'permissions' => 1]);
		$seen = null;
		$objects = new RemoteSharedObjects(
			$this->db([$this->row()]),
			$this->clients($this->response(200, $body), $seen),
			$this->createMock(LoggerInterface::class)
		);

		$rows = $objects->forUser('bob');

		$this->assertSame('https://nc-a.example/index.php/apps/openregister/api/federated/grants/object', $seen[0]);
		$this->assertSame('tok', $seen[1]['headers'][RemoteSharedObjects::TOKEN_HEADER]);
		$this->assertCount(1, $rows);
		$this->assertSame(7, $rows[0]['shareId']);
		$this->assertSame(self::UUID, $rows[0]['id']);
		$this->assertSame('Nota', $rows[0]['name']);
		$this->assertSame('https://nc-a.example', $rows[0]['remote']);
		$this->assertSame('alice', $rows[0]['owner']);
		$this->assertSame(1, $rows[0]['permissions']);
	}

	public function testAnOrdinaryIncomingFolderIsNotAskedFor(): void {
		$client = $this->createMock(IClient::class);
		$client->expects($this->never())->method('get');
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$objects = new RemoteSharedObjects($this->db([$this->row('/Projects')]), $clients, $this->createMock(LoggerInterface::class));

		$this->assertSame([], $objects->forUser('bob'));
	}

	public function testARevokedGrantDropsOut(): void {
		$objects = new RemoteSharedObjects(
			$this->db([$this->row()]),
			$this->clients($this->response(404, '{"message":"Not found"}')),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame([], $objects->forUser('bob'));
	}

	public function testAnUnreachableOriginDropsOut(): void {
		$objects = new RemoteSharedObjects($this->db([$this->row()]), $this->clients(null), $this->createMock(LoggerInterface::class));

		$this->assertSame([], $objects->forUser('bob'));
	}

	public function testAnAnswerForAnotherObjectIsRefused(): void {
		$body = json_encode(['object' => ['id' => 'ffffffff-6d1a-4c55-9f43-2f3a1c9b7e10']]);
		$objects = new RemoteSharedObjects(
			$this->db([$this->row()]),
			$this->clients($this->response(200, $body)),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame([], $objects->forUser('bob'));
	}

	public function testOneAnswersNullWhenTheShareIsNotTheCallers(): void {
		$objects = new RemoteSharedObjects($this->db([]), $this->clients(null), $this->createMock(LoggerInterface::class));

		$this->assertNull($objects->one('bob', 7));
	}
}
