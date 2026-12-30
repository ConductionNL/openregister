<?php

/**
 * Deferred read rows on PostgreSQL, and a flush whose write fails.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The response has gone out when the read rows are written, so a failed write is
 * rolled back (when the flush opened the transaction) and logged, never thrown.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AuditTrailMapperDeferredReadFailureTest extends TestCase {

	/**
	 * What the connection was asked to do, in order.
	 *
	 * @var list<string>
	 */
	private array $calls = [];

	private function db(bool $callerTransaction): IDBConnection {
		$open = $callerTransaction;
		$db   = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturnCallback(static function () use (&$open): bool {
			return $open;
		});
		$db->method('beginTransaction')->willReturnCallback(function () use (&$open): void {
			$this->calls[] = 'begin';
			$open = true;
		});
		$db->method('rollBack')->willReturnCallback(function () use (&$open): void {
			$this->calls[] = 'rollBack';
			$open = false;
		});
		$db->method('commit')->willReturnCallback(function (): void {
			$this->calls[] = 'commit';
		});
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$db->method('executeStatement')->willReturnCallback(function (string $sql): int {
			$this->calls[] = $sql;
			return 0;
		});

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method($this->anything())->willReturnSelf();
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('executeStatement')->willThrowException(new RuntimeException('disk full'));
		$db->method('getQueryBuilder')->willReturn($qb);

		return $db;
	}

	private function mapper(IDBConnection $db, LoggerInterface $logger): AuditTrailMapper {
		return new AuditTrailMapper(
			db: $db,
			services: new AuditTrailMapperServices(
				container: $this->createMock(ContainerInterface::class),
				logger: $logger,
				userSession: $this->createMock(IUserSession::class),
				request: $this->createMock(IRequest::class)
			)
		);
	}

	private static function object(int $id): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId($id);
		$object->setUuid(sprintf('11111111-1111-4111-8111-%012d', $id));
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['name' => 'object '.$id]);

		return $object;
	}

	private function loggerExpectingOneError(int $rows): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[AuditTrailMapper] Could not write the read rows of this request',
			$this->callback(static fn (array $context): bool => $context['rows'] === $rows && $context['exception'] instanceof RuntimeException)
		);

		return $logger;
	}

	public function testAFailedWriteOnPostgresIsRolledBackAndLogged(): void {
		$mapper = $this->mapper($this->db(false), $this->loggerExpectingOneError(2));
		$mapper->deferRead(object: self::object(1));
		$mapper->deferRead(object: self::object(2));

		$mapper->flushDeferredReads();

		$this->assertSame(['begin', 'SET LOCAL synchronous_commit = off', 'rollBack'], $this->calls);
	}

	public function testInsideTheCallersTransactionTheFailureLeavesItAlone(): void {
		$mapper = $this->mapper($this->db(true), $this->loggerExpectingOneError(1));
		$mapper->deferRead(object: self::object(1));

		$mapper->flushDeferredReads();

		$this->assertSame([], $this->calls);
	}
}
