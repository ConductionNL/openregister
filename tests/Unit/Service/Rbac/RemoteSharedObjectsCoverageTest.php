<?php

/**
 * RemoteSharedObjects: one share by id, an unreadable share table and an origin answering no object.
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
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RemoteSharedObjectsCoverageTest extends TestCase {

	private const UUID = '0b6f6f4e-6d1a-4c55-9f43-2f3a1c9b7e10';

	/**
	 * A query builder answering the given rows, recording the named parameters.
	 *
	 * @param list<array<string, mixed>>|null $rows   The rows, or null to make executeQuery() throw
	 * @param array                           $params The bound parameters, collected
	 *
	 * @return IDBConnection
	 */
	private function db(?array $rows, array &$params=[]): IDBConnection {
		$query = $this->createMock(IQueryBuilder::class);
		$query->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$query->method('createNamedParameter')->willReturnCallback(
			static function ($value) use (&$params): string {
				$params[] = $value;
				return ':p';
			}
		);
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'setMaxResults'] as $fluent) {
			$query->method($fluent)->willReturnSelf();
		}

		if ($rows === null) {
			$query->method('executeQuery')->willThrowException(new RuntimeException('no such table'));
		} else {
			$result = $this->createMock(IResult::class);
			$result->method('fetchAll')->willReturn($rows);
			$query->method('executeQuery')->willReturn($result);
		}

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);
		return $db;
	}//end db()

	/**
	 * Clients whose single client answers with the given status and body.
	 *
	 * @param int    $status The status code
	 * @param string $body   The body
	 *
	 * @return IClientService
	 */
	private function clients(int $status, string $body): IClientService {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);

		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturn($response);

		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		return $clients;
	}//end clients()

	/**
	 * A share_external row naming the object.
	 *
	 * @return array<string, mixed>
	 */
	private function row(): array {
		return ['id' => '9', 'remote' => 'https://nc-a.example/', 'share_token' => 'tok', 'name' => self::UUID, 'owner' => 'alice'];
	}//end row()

	/**
	 * one() narrows the query to the share id and answers the origin's object.
	 *
	 * @return void
	 */
	public function testOneAnswersTheObjectOfTheGivenShare(): void {
		$params  = [];
		$body    = json_encode(['object' => ['id' => self::UUID], 'permissions' => 3]);
		$objects = new RemoteSharedObjects(
			$this->db([$this->row()], $params),
			$this->clients(200, (string)$body),
			$this->createMock(LoggerInterface::class)
		);

		$row = $objects->one('bob', 9);

		$this->assertSame(['bob', 1, 9], $params);
		$this->assertSame(9, $row['shareId']);
		$this->assertSame(self::UUID, $row['name']);
		$this->assertSame(3, $row['permissions']);
		$this->assertSame(['id' => self::UUID], $row['object']);
	}//end testOneAnswersTheObjectOfTheGivenShare()

	/**
	 * A share table that cannot be read logs a warning and lists nothing.
	 *
	 * @return void
	 */
	public function testUnreadableShareTableListsNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[RemoteSharedObjects] Could not read the incoming shares', ['exception' => 'no such table']);

		$objects = new RemoteSharedObjects($this->db(null), $this->clients(200, '{}'), $logger);

		$this->assertSame([], $objects->forUser('bob'));
	}//end testUnreadableShareTableListsNothing()

	/**
	 * An origin answering without an object (or no JSON at all) drops out.
	 *
	 * @return void
	 */
	public function testAnAnswerWithoutAnObjectDropsOut(): void {
		foreach (['not json', '{"object":"text"}', '[]'] as $body) {
			$objects = new RemoteSharedObjects(
				$this->db([$this->row()]),
				$this->clients(200, $body),
				$this->createMock(LoggerInterface::class)
			);
			$this->assertNull($objects->one('bob', 9), $body);
		}
	}//end testAnAnswerWithoutAnObjectDropsOut()
}//end class
