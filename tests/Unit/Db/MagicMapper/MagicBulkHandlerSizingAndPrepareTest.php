<?php

/**
 * MagicBulkHandler: packet-size buffer tiers, failure fallbacks, relation
 * column preparation and the SQLite column catalogue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Db\MagicMapper\BulkUpsertCommand;
use OCA\OpenRegister\Db\RegisterSchema;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkUpsertSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\DateTimeNormalizer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowMetadata::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectVersionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\BulkUpsertCommand::class)]
class MagicBulkHandlerSizingAndPrepareTest extends TestCase {

	/** @var IDBConnection&MockObject */
	private IDBConnection&MockObject $db;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function makeHandler(): MagicBulkHandler {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(static fn (string $key, mixed $default) => $default);

		return new MagicBulkHandler(
			new MagicTableSql($this->db, $config, $this->logger),
			new DateTimeNormalizer($this->logger)
		);
	}

	private function call(MagicBulkHandler $handler, string $method, mixed ...$args): mixed {
		// Packet sizing and the column catalogue live in collaborators the handler builds.
		$moved = [
			'packetSizeBuffer'        => ['packets', 'packetSizeBuffer'],
			'getMaxAllowedPacketSize' => ['packets', 'getMaxAllowedPacketSize'],
			'getTableColumns'         => ['columns', 'of'],
		];
		$target = $handler;
		if (isset($moved[$method]) === true) {
			$target = (new ReflectionProperty(MagicBulkHandler::class, $moved[$method][0]))->getValue($handler);
			$method = $moved[$method][1];
		}

		$reflection = new ReflectionMethod($target, $method);
		$reflection->setAccessible(true);

		return $reflection->invoke($target, ...$args);
	}

	private function mysqlWithPacket(string $value): void {
		$this->db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(['Variable_name' => 'max_allowed_packet', 'Value' => $value]);
		$this->db->expects($this->once())->method('executeQuery')
			->with("SHOW VARIABLES LIKE 'max_allowed_packet'")
			->willReturn($result);
	}

	/**
	 * @return array<string, array{0: string, 1: float}>
	 */
	public static function packetTiers(): array {
		return [
			'above 64 MB uses 60%' => [(string) (64 * 1024 * 1024 + 1), 0.6],
			'above 32 MB uses 50%' => [(string) (32 * 1024 * 1024 + 1), 0.5],
			'above 16 MB uses 40%' => [(string) (16 * 1024 * 1024 + 1), 0.4],
			'exactly 16 MB uses 30%' => [(string) (16 * 1024 * 1024), 0.3],
		];
	}

	#[DataProvider('packetTiers')]
	public function testTheBufferFollowsThePacketSizeTier(string $packet, float $buffer): void {
		$this->mysqlWithPacket($packet);
		$handler = $this->makeHandler();

		self::assertSame($buffer, $this->call($handler, 'packetSizeBuffer'));
		self::assertSame((int) $packet, $this->call($handler, 'getMaxAllowedPacketSize'));
	}

	public function testAFailedPacketQueryFallsBackToSixteenMegabytes(): void {
		$this->db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		$this->db->expects($this->once())->method('executeQuery')->willThrowException(new \RuntimeException('denied'));

		self::assertSame(16777216, $this->call($this->makeHandler(), 'getMaxAllowedPacketSize'));
	}

	public function testAPacketProbeThatThrowsKeepsTheDefaultBufferAndLogs(): void {
		$this->db->method('getDatabaseProvider')->willThrowException(new \RuntimeException('no provider'));
		$this->logger->expects($this->once())->method('debug')->with(
			'[MagicBulkHandler] Could not size the packet buffer, keeping the default',
			['exception' => 'no provider']
		);

		self::assertSame(0.5, $this->call($this->makeHandler(), 'packetSizeBuffer'));
	}

	public function testNoObjectsGiveTheDefaultChunkSizeWithoutAskingTheDatabase(): void {
		$this->db->expects($this->never())->method('getDatabaseProvider');
		$this->db->expects($this->never())->method('executeQuery');

		self::assertSame(50, $this->call($this->makeHandler(), 'calculateOptimalChunkSize', []));
	}

	public function testRelationsAreStoredAsJsonListOrKeptAsString(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(4);

		$objects = [
			['@self' => ['uuid' => 'u-array', 'relations' => ['a' => 'x-1', 'b' => 'x-2']]],
			['@self' => ['uuid' => 'u-string', 'relations' => '["y-1"]']],
			['@self' => ['uuid' => 'u-empty', 'relations' => '']],
			['uuid' => 'u-flat', 'relations' => ['z-1']],
		];

		$command  = new BulkUpsertCommand(objects: $objects, table: new RegisterSchema(register: $register, schema: $schema), tableName: 't');
		$prepared = $this->call($this->makeHandler(), 'preparedRows', $command);

		self::assertCount(4, $prepared);
		self::assertSame('u-array', $prepared[0]['_uuid']);
		self::assertSame(3, $prepared[0]['_register']);
		self::assertSame(4, $prepared[0]['_schema']);
		self::assertSame('["x-1","x-2"]', $prepared[0]['_relations']);
		self::assertSame('["y-1"]', $prepared[1]['_relations']);
		self::assertArrayNotHasKey('_relations', $prepared[2], 'an empty string is invalid JSON and is not stored');
		self::assertSame('["z-1"]', $prepared[3]['_relations']);
	}

	public function testOnSqliteTheColumnsComeFromThePragma(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new SqlitePlatform());
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([
			['name' => '_uuid', 'type' => 'VARCHAR(255)', 'required' => 1, 'dflt_value' => null],
			['name' => 'title', 'type' => 'TEXT', 'required' => 0, 'dflt_value' => null],
		]);
		$stmt = $this->createMock(IPreparedStatement::class);
		$stmt->expects($this->once())->method('execute')->with(['oc_openregister_table_1_2'])->willReturn($result);
		$this->db->expects($this->once())->method('prepare')
			->with($this->stringContains('pragma_table_info'))
			->willReturn($stmt);

		self::assertSame(['_uuid', 'title'], $this->call($this->makeHandler(), 'getTableColumns', 'openregister_table_1_2'));
	}
}
