<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\BulkRowChecks;
use OCA\OpenRegister\Service\Object\BulkSaveReporting;
use OCA\OpenRegister\Service\Object\BulkSaveSession;
use OCA\OpenRegister\Service\Object\BulkSaveStores;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkChunkRun;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveRun;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The small branches of SaveObjects a normal bulk save does not take: the
 * large-run log lines, an empty preparation, the absent validator, a row that
 * opts out of its schema, a chunk with nothing left after transformation, and
 * the transaction a system operation wraps around a chunk's rows.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObjects::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkRowChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveReporting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveSession::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObjects\BulkChunkRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveTimings::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObjects\PersistedChunk::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkSaveGroup::class)]
final class SaveObjectsDefensiveBranchesTest extends TestCase {

	private SaveObjects $service;

	/** @var MagicMapper&MockObject */
	private MagicMapper $tables;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Build the service, with or without a database connection.
	 *
	 * @param IDBConnection|null $db The connection.
	 *
	 * @return void
	 */
	private function build(?IDBConnection $db = null): void {
		$this->tables = $this->createMock(MagicMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new SaveObjects(
			stores: new BulkSaveStores(
				catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
					registers: $this->createMock(RegisterMapper::class),
					schemas: $this->createMock(SchemaMapper::class),
					tables: $this->tables
				),
				saveHandler: $this->createMock(SaveObject::class)
			),
			session: new BulkSaveSession(userSession: $this->createMock(IUserSession::class), organisationService: $this->createMock(OrganisationService::class)),
			reporting: new BulkSaveReporting(logger: $this->logger, db: $db),
			checks: new BulkRowChecks()
		);
	}

	protected function setUp(): void {
		parent::setUp();
		$this->build();
	}

	/**
	 * Call a private method of the service.
	 *
	 * @param string $name    The method.
	 * @param mixed  ...$args The arguments.
	 *
	 * @return mixed
	 */
	private function call(string $name, mixed ...$args): mixed {
		return (new ReflectionMethod(SaveObjects::class, $name))->invoke($this->service, ...$args);
	}

	/**
	 * A chunk over an empty result.
	 *
	 * @return BulkChunkRun
	 */
	private static function chunk(): BulkChunkRun {
		$run = new BulkSaveRun();
		$run->events = false;
		$run->audit = false;
		return new BulkChunkRun(
			result: [
				'saved' => [], 'updated' => [], 'unchanged' => [], 'invalid' => [], 'errors' => [],
				'statistics' => ['saved' => 0, 'updated' => 0, 'unchanged' => 0, 'invalid' => 0, 'errors' => 0],
			],
			run: $run
		);
	}

	public function testALargeSingleSchemaRunLogsItsStart(): void {
		$run = new BulkSaveRun();
		$run->schema = 5;
		$this->logger->expects($this->once())
			->method('debug')
			->with('Starting single-schema bulk save operation', ['totalObjects' => 10001, 'operation' => 'single-schema']);

		$this->call('logBulkSaveStart', $run, 10001);
		// At the limit nothing is logged.
		$this->call('logBulkSaveStart', $run, 10000);
	}

	public function testALargeMixedSchemaRunLogsItsStart(): void {
		$this->logger->expects($this->once())
			->method('debug')
			->with('Starting mixed-schema bulk save operation', ['totalObjects' => 1001, 'operation' => 'mixed-schema']);

		$this->call('logBulkSaveStart', new BulkSaveRun(), 1001);
		$this->call('logBulkSaveStart', new BulkSaveRun(), 1000);
	}

	public function testALargeSingleSchemaPreparationLogsItsSpeed(): void {
		$this->logger->expects($this->once())
			->method('debug')
			->with(
				'Single-schema preparation completed',
				$this->callback(static fn (array $context): bool => $context['objectsProcessed'] === 10001 && $context['timeMs'] >= 0 && $context['speed'] > 0)
			);

		$this->call('logSingleSchemaPreparation', array_fill(0, 10001, []), microtime(true));
		$this->call('logSingleSchemaPreparation', array_fill(0, 10000, []), microtime(true));
	}

	public function testARunWithNothingPreparedSaysSo(): void {
		$run = new BulkSaveRun();
		$run->result = ['errors' => [['error' => 'earlier', 'type' => 'X']]];

		$this->assertSame(
			[
				'errors' => [
					['error' => 'earlier', 'type' => 'X'],
					['error' => 'No objects were successfully prepared for bulk save', 'type' => 'NoObjectsPreparedException'],
				],
			],
			$this->call('nothingPreparedResult', $run)
		);
	}

	public function testThePreparedShareOfNothingIsZero(): void {
		$this->assertSame(0, $this->call('preparedShare', 0, 4));
		$this->assertSame(25.0, $this->call('preparedShare', 1, 4));
	}

	public function testWithoutAValidatorNothingIsRefused(): void {
		$schema = new Schema();
		$this->assertNull($this->call('validationFailure', ['a' => 1], $schema));
		$this->assertNull($this->call('chunkSchemaRefusal', $schema, ['a' => 1]));
	}

	public function testARowWhoseSchemaIsFalseIsLeftAlone(): void {
		$row = ['@self' => ['schema' => false], 'title' => 'x'];
		$this->assertSame($row, $this->call('prepareMixedSchemaObject', $row, []));
	}

	public function testPreValidationCascadingMintsAUuidWhenNoneIsGiven(): void {
		[$object, $uuid] = $this->call('handlePreValidationCascading', ['a' => 1], null);

		$this->assertSame(['a' => 1], $object);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
		$this->assertSame('given', $this->call('handlePreValidationCascading', ['a' => 1], 'given')[1]);
	}

	public function testWithoutASessionUserTheSuppliedOwnerIsKept(): void {
		$this->assertSame('bob', $this->call('stampedOwner', ['owner' => 'bob'], null));
		$this->assertNull($this->call('stampedOwner', ['owner' => ''], null));

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->assertSame('alice', $this->call('stampedOwner', ['owner' => 'bob'], $user));
	}

	public function testAChunkWithNoRowsLeftAfterTransformationPersistsNothing(): void {
		$this->tables->expects($this->never())->method('ultraFastBulkSaveGroup');

		$this->assertSame([], $this->call('guardedChunkRows', self::chunk(), []));
	}

	public function testASystemOperationRollsAFailedChunkBack(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('rollBack');
		$db->expects($this->never())->method('commit');
		$this->build(db: $db);
		$this->tables->method('ultraFastBulkSaveGroup')->willThrowException(new RuntimeException('deadlock'));

		$chunk = self::chunk();
		try {
			(new SystemOperationContext())->run(fn () => $this->call('persistChunkRows', $chunk, [['uuid' => 'u-1']]));
			$this->fail('The failure must be rethrown after the rollback.');
		} catch (RuntimeException $e) {
			$this->assertSame('deadlock', $e->getMessage());
		}
	}

	public function testASystemOperationCommitsAChunk(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('commit');
		$db->expects($this->never())->method('rollBack');
		$this->build(db: $db);
		$this->tables->expects($this->once())->method('ultraFastBulkSaveGroup')->willReturn([]);

		$chunk = self::chunk();
		(new SystemOperationContext())->run(fn () => $this->call('persistChunkRows', $chunk, [['uuid' => 'u-1']]));

		$this->assertArrayHasKey('processingTimeMs', $chunk->result['statistics']);
	}
}
