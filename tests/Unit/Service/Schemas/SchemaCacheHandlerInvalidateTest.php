<?php

/**
 * SchemaCacheHandler::invalidate() drops the stored cache and the mapper's find cache, even when the delete fails.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use Exception;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandler;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\SchemaCacheHandler::class)]
final class SchemaCacheHandlerInvalidateTest extends TestCase {

	/**
	 * A failed delete still clears the mapper's find cache and logs the invalidation with no rows deleted.
	 *
	 * @return void
	 */
	public function testInvalidateClearsTheMapperFindCache(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new Exception('no cache table'));

		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->once())->method('clearFindCache')->with(12);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with(
				'[SchemaCacheHandler] Schema cache invalidated',
				$this->callback(static fn (array $ctx): bool => $ctx['schemaId'] === 12 && $ctx['operation'] === 'mutate' && $ctx['deletedEntries'] === 0)
			);

		(new SchemaCacheHandler($db, $mapper, $logger))->invalidate(12);
	}//end testInvalidateClearsTheMapperFindCache()
}//end class
