<?php

/**
 * The read registration is asserted from its CALLERS, not only the class.
 *
 * A ReadHistoryService with a full test suite and no call site would record
 * nothing. These tests drive the real callers (GetObject::find(), the
 * ObjectService processing-log hook, the search handler's ordering and
 * `@self.viewedAt`) and assert they reach the abstraction.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessingReadsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Service\Interaction\ReadHistoryService;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ObjectReadChecks;
use OCA\OpenRegister\Service\Object\ReadScope;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCP\AppFramework\IAppContainer;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GetObjectReadAudit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GetObjectSourceReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GetObjectTableListing::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\GetObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GetObjectSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectFindRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ReadScope::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ObjectReadChecks::class)]
class ReadRegistrationWiringTest extends TestCase {

	/**
	 * GetObject::find() registers the read through ReadHistoryService, and
	 * skips it for a call with the per-call `_audit` opt-out.
	 *
	 * @return void
	 */
	public function testGetObjectRegistersTheReadThroughTheAbstraction(): void {
		$object = new ObjectEntity();
		$object->setUuid('uuid-a');

		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('find')->willReturn($object);

		$history = $this->createMock(ReadHistoryInterface::class);
		// Only the audited find registers a read; the `_audit: false` one does not call the port.
		$history->expects($this->once())
			->method('registerAuditRead')
			->willReturnCallback(
				function (ObjectEntity $read) use ($object): ?AuditTrail {
					$this->assertSame($object, $read);
					return new AuditTrail();
				}
			);

		$getObject = new GetObject(
			$mapper,
			new \OCA\OpenRegister\Service\Object\GetObjectReadAudit(
				$this->createMock(AuditTrailMapper::class),
				$history
			),
			new \OCA\OpenRegister\Service\Object\GetObjectSources(
				$this->createMock(ObjectSourceRegistry::class),
				$this->createMock(LoggerInterface::class)
			)
		);

		$getObject->find(request: new ObjectFindRequest(id: 'uuid-a', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: true)));
		$getObject->find(request: new ObjectFindRequest(id: 'uuid-a', extend: [], files: false, checks: new ObjectReadChecks(rbac: true, multitenancy: true, audit: false)));
	}//end testGetObjectRegistersTheReadThroughTheAbstraction()

	/**
	 * ObjectService's processing-log hook goes through the Core processing-reads port.
	 *
	 * @return void
	 */
	public function testObjectServiceLogsProcessingThroughTheAbstraction(): void {
		$object = new ObjectEntity();

		$history = $this->createMock(ProcessingReadsInterface::class);
		$history->expects($this->once())->method('registerProcessingRead')->with($object);

		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->with(ProcessingReadsInterface::class)->willReturn($history);

		$service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
		$logger = $this->createMock(LoggerInterface::class);
		(function () use ($container, $logger): void {
			$this->container = $container;
			$this->logger = $logger;
		})->call($service);

		$hook = new \ReflectionMethod(ObjectService::class, 'logProcessingRead');
		$hook->invoke($service, $object);
	}//end testObjectServiceLogsProcessingThroughTheAbstraction()

	/**
	 * A `_recent` page is ordered by the history's position, through bound
	 * parameters and with no table name in the SQL (openregister#4507).
	 *
	 * @return void
	 */
	public function testTheRecencyOrderFollowsTheHistory(): void {
		$params = [];
		$orders = [];

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(
			function ($value) use (&$params): string {
				$params[] = $value;
				return ':p'.(count($params) - 1);
			}
		);
		$qb->method('createFunction')->willReturnCallback(
			function (string $sql): IQueryFunction {
				$function = $this->createMock(IQueryFunction::class);
				$function->method('__toString')->willReturn($sql);
				return $function;
			}
		);
		$qb->method('addOrderBy')->willReturnCallback(
			function ($sort, $direction) use (&$orders, $qb) {
				$orders[] = [(string)$sort, $direction];
				return $qb;
			}
		);

		$handler = (new ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		$order = new \ReflectionMethod(MagicSearchHandler::class, 'applyRecencyOrder');

		$applied = $order->invoke(
			$handler,
			$qb,
			['uuid-b' => '2026-10-09T10:00:00+00:00', 'uuid-a' => '2026-10-08T09:00:00+00:00']
		);

		$this->assertTrue($applied);
		$this->assertSame(['uuid-b', 'uuid-a'], $params);
		$this->assertSame(
			[
				['CASE t._uuid WHEN :p0 THEN 0 WHEN :p1 THEN 1 ELSE 2 END', 'ASC'],
				['t._id', 'ASC'],
			],
			$orders
		);
		$this->assertStringNotContainsString('audit', $orders[0][0]);
	}//end testTheRecencyOrderFollowsTheHistory()

	/**
	 * Without a history the default order stays.
	 *
	 * @return void
	 */
	public function testNoHistoryNoRecencyOrder(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('addOrderBy');

		$handler = (new ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		$order = new \ReflectionMethod(MagicSearchHandler::class, 'applyRecencyOrder');

		$this->assertFalse($order->invoke($handler, $qb, null));
	}//end testNoHistoryNoRecencyOrder()

	/**
	 * Each object on a `_recent` page carries `@self.viewedAt`, and only there.
	 *
	 * @return void
	 */
	public function testViewedAtLandsInSelf(): void {
		$seen = new ObjectEntity();
		$seen->setUuid('uuid-a');
		$other = new ObjectEntity();
		$other->setUuid('uuid-z');

		$handler = (new ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		$apply = new \ReflectionMethod(MagicSearchHandler::class, 'applyViewedAt');
		$apply->invoke($handler, [$seen, $other], ['uuid-a' => '2026-10-09T10:00:00+00:00']);

		$this->assertSame('2026-10-09T10:00:00+00:00', $seen->getObjectArray()['viewedAt'] ?? null);
		$this->assertArrayNotHasKey('viewedAt', $other->getObjectArray());
	}//end testViewedAtLandsInSelf()
}//end class
