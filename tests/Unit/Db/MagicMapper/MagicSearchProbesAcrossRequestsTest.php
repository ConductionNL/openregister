<?php

/**
 * The search's catalogue probes keep a "present" answer across requests, and ask again while absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\ICache;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
class MagicSearchProbesAcrossRequestsTest extends TestCase {

	private function memory(): ICache {
		$stored = [];
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$stored): mixed {
			return ($stored[$key] ?? null);
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$stored): bool {
			$stored[$key] = $value;
			return true;
		});

		return $cache;
	}

	private function postgres(mixed $count, int $asked): IDBConnection {
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn($count);
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturn($result);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$db->expects($this->exactly($asked))->method('prepare')->willReturn($statement);

		return $db;
	}

	public function testAnInstalledTrigramExtensionIsAskedOnceAcrossRequests(): void {
		$cache = $this->memory();
		$db = $this->postgres('1', 1);

		// Two requests: a new probe each, one cache between them.
		$this->assertTrue((new MagicPgTrgmProbe($db, new NullLogger(), $cache))->available());
		$this->assertTrue((new MagicPgTrgmProbe($db, new NullLogger(), $cache))->available());
	}

	public function testAMissingTrigramExtensionIsAskedEveryRequest(): void {
		$cache = $this->memory();
		$db = $this->postgres(0, 2);

		$this->assertFalse((new MagicPgTrgmProbe($db, new NullLogger(), $cache))->available());
		$this->assertFalse((new MagicPgTrgmProbe($db, new NullLogger(), $cache))->available());
	}

	public function testThePresentFoldFunctionIsAskedOnceAcrossRequests(): void {
		$cache = $this->memory();
		$db = $this->postgres('1', 1);

		$this->assertTrue((new MagicUnaccentProbe($db, new NullLogger(), $cache))->available());
		$this->assertTrue((new MagicUnaccentProbe($db, new NullLogger(), $cache))->available());
	}

	public function testAMissingFoldFunctionIsAskedEveryRequest(): void {
		$cache = $this->memory();
		$db = $this->postgres(0, 2);

		$this->assertSame(MagicUnaccentProbe::REASON_NO_EXTENSION, (new MagicUnaccentProbe($db, new NullLogger(), $cache))->reason());
		$this->assertSame(MagicUnaccentProbe::REASON_NO_EXTENSION, (new MagicUnaccentProbe($db, new NullLogger(), $cache))->reason());
	}
}
