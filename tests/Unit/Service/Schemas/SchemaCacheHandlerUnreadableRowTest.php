<?php

/**
 * SchemaCacheHandler treats a cached schema row it cannot rebuild as a miss, and logs it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandler;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\SchemaCacheHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaCacheCodec::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaCacheTable::class)]
final class SchemaCacheHandlerUnreadableRowTest extends TestCase {

	/**
	 * A cached row whose created date does not parse rebuilds no schema.
	 *
	 * @return void
	 */
	public function testAnUnreadableCachedRowIsAMiss(): void {
		$data = [
			'id' => 5, 'uuid' => 'u-5', 'title' => 'Zaak', 'version' => '1.0.0', 'description' => null, 'summary' => null,
			'required' => [], 'properties' => [], 'archive' => [], 'configuration' => [], 'source' => null,
			'organisation' => null, 'owner' => null, 'created' => 'not a date',
		];

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(['cache_data' => json_encode($data), 'expires' => null]);

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[SchemaCacheHandler] Failed to reconstruct schema from cache', $this->callback(static fn (array $ctx): bool => $ctx['schemaId'] === 5));

		$handler = new SchemaCacheHandler($db, $this->createMock(SchemaMapperInterface::class), $logger);

		$this->assertNull((new \ReflectionMethod(SchemaCacheHandler::class, 'schemaFromDatabaseCache'))->invoke($handler, 5, 'schema_5'));
	}//end testAnUnreadableCachedRowIsAMiss()
}//end class
