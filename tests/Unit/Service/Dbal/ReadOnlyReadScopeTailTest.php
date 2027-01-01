<?php

/**
 * ReadOnlyReadScopeTailTest: a read-only transaction that never opened is not rolled back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dbal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The close of a scope whose opening statement failed.
 */
#[CoversClass(ReadOnlyReadScope::class)]
class ReadOnlyReadScopeTailTest extends TestCase {

	/**
	 * When the opening statement fails, the read never runs and nothing is rolled back or committed.
	 *
	 * @return void
	 */
	public function testAFailedOpenIsNotClosed(): void {
		$connection = $this->createMock(Connection::class);
		$connection->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$connection->method('isTransactionActive')->willReturn(true);
		$connection->method('executeStatement')->willThrowException(new RuntimeException('read only transactions refused'));
		$connection->expects($this->never())->method('rollBack');
		$connection->expects($this->never())->method('commit');

		$read = false;
		try {
			(new ReadOnlyReadScope())->run($connection, static function () use (&$read): string {
				$read = true;
				return 'rows';
			});
			$this->fail('the failed open was swallowed');
		} catch (RuntimeException $e) {
			$this->assertSame('read only transactions refused', $e->getMessage());
		}

		$this->assertFalse($read);
	}//end testAFailedOpenIsNotClosed()
}//end class
