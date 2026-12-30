<?php

/**
 * How a deferred read row is written: with its new id only when an audit sink ships it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Audit\AuditSinkShipperInterface;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The read-row writer: a configured sink gets rows that carry their id, otherwise the id round trip is skipped.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
class AuditTrailMapperReadRowWriterTest extends TestCase {

	/**
	 * The migrated audit table.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
	}//end setUp()

	/**
	 * The mapper with this container, logging into this logger.
	 *
	 * @param ContainerInterface $container The container the sink is looked up in.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(ContainerInterface $container, LoggerInterface $logger): AuditTrailMapper {
		return new AuditTrailMapper(
			db: $this->database->idbConnection(),
			services: new AuditTrailMapperServices(
				container: $container,
				logger: $logger,
				userSession: $this->createMock(IUserSession::class),
				request: $this->createMock(IRequest::class)
			)
		);
	}//end mapper()

	/**
	 * An object to read.
	 *
	 * @param int $id The object id.
	 *
	 * @return ObjectEntity
	 */
	private static function object(int $id): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId($id);
		$object->setUuid(sprintf('22222222-2222-4222-8222-%012d', $id));
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['name' => 'object '.$id]);

		return $object;
	}//end object()

	/**
	 * The ids of the read rows in the table.
	 *
	 * @return list<int>
	 */
	private function readRowIds(): array {
		$qb = $this->database->idbConnection()->getQueryBuilder();
		$qb->select('id')->from('openregister_audit_trails')->where($qb->expr()->eq('action', $qb->createNamedParameter('read')))->orderBy('id');
		$result = $qb->executeQuery();
		$ids    = [];
		while (($row = $result->fetch()) !== false) {
			$ids[] = (int)$row['id'];
		}

		$result->closeCursor();
		return $ids;
	}//end readRowIds()

	/**
	 * A configured sink is shipped the rows with the ids the database gave them.
	 *
	 * @return void
	 */
	public function testAConfiguredSinkGetsRowsCarryingTheirIds(): void {
		$shipped = [];
		$sink    = $this->createMock(AuditSinkShipperInterface::class);
		$sink->method('isConfigured')->willReturn(true);
		$sink->expects($this->once())->method('shipMany')->willReturnCallback(
			function (array $entries) use (&$shipped): int {
				$shipped = array_map(static fn (AuditTrail $entry): ?int => $entry->getId(), $entries);
				return count($entries);
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(AuditSinkShipperInterface::class)->willReturn($sink);

		$mapper = $this->mapper(container: $container, logger: $this->createMock(LoggerInterface::class));
		$first  = $mapper->deferRead(object: self::object(1));
		$second = $mapper->deferRead(object: self::object(2));
		$mapper->flushDeferredReads();

		$ids = $this->readRowIds();
		$this->assertCount(2, $ids);
		$this->assertSame($ids, [$first->getId(), $second->getId()]);
		$this->assertSame($ids, $shipped);
	}//end testAConfiguredSinkGetsRowsCarryingTheirIds()

	/**
	 * A sink that is registered but not configured: the rows are written without reading back an id, nothing is shipped.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredSinkLeavesTheIdRoundTripOut(): void {
		$sink = $this->createMock(AuditSinkShipperInterface::class);
		$sink->method('isConfigured')->willReturn(false);
		$sink->expects($this->never())->method('shipMany');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($sink);

		$mapper = $this->mapper(container: $container, logger: $this->createMock(LoggerInterface::class));
		$entry  = $mapper->deferRead(object: self::object(3));
		$mapper->flushDeferredReads();

		$this->assertCount(1, $this->readRowIds());
		$this->assertNull($entry->getId());
	}//end testAnUnconfiguredSinkLeavesTheIdRoundTripOut()

	/**
	 * No sink registered yet (the container throws): the rows are still written, without an id and without an error.
	 *
	 * @return void
	 */
	public function testAnUnregisteredSinkStillWritesTheRows(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$mapper = $this->mapper(container: $container, logger: $logger);
		$first  = $mapper->deferRead(object: self::object(4));
		$mapper->deferRead(object: self::object(5));
		$mapper->flushDeferredReads();

		$this->assertCount(2, $this->readRowIds());
		$this->assertNull($first->getId());
	}//end testAnUnregisteredSinkStillWritesTheRows()
}//end class
