<?php

/**
 * DeletedListing: the trash bin page, with deletion windows and optional destroyed tombstones.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the trash bin listing.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\DeletedAccess;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedListing;
use OCA\OpenRegister\Controller\Support\DeletedStore;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\DestructionQuery;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use OCA\OpenRegister\Service\Deletion\DeletionRetention;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindow;
use OCA\OpenRegister\Service\Deletion\DeletionWindowQuery;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Object\RenderObjectInterface;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for DeletedListing.
 */
class DeletedListingTest extends TestCase {

	/**
	 * The object mapper.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $objects;

	/**
	 * The audit trail mapper.
	 *
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface&MockObject $audit;

	/**
	 * The deletion window service.
	 *
	 * @var DeletionWindowService&MockObject
	 */
	private DeletionWindowService&MockObject $windows;

	/**
	 * The renderer.
	 *
	 * @var RenderObjectInterface&MockObject
	 */
	private RenderObjectInterface&MockObject $render;

	/**
	 * The authorizer.
	 *
	 * @var DeletedObjectAuthorizerInterface&MockObject
	 */
	private DeletedObjectAuthorizerInterface&MockObject $authorizer;

	/**
	 * The user session (alice).
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock the collaborators; alice is logged in.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects     = $this->createMock(MagicMapperInterface::class);
		$this->audit       = $this->createMock(AuditTrailMapperInterface::class);
		$this->windows     = $this->createMock(DeletionWindowService::class);
		$this->render      = $this->createMock(RenderObjectInterface::class);
		$this->authorizer  = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
	}

	/**
	 * The listing over a request with these parameters.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return DeletedListing
	 */
	private function listing(array $params=[]): DeletedListing {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => array_key_exists($key, $params) ? $params[$key] : $default
		);
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		return new DeletedListing(
			services: new DeletedControllerServices(
				store: new DeletedStore(
					objectEntityMapper: $this->objects,
					registerMapper: $this->createMock(RegisterMapperInterface::class),
					auditTrailMapper: $this->audit,
					deletion: new DeletionServiceBundle(
						window: $this->windows,
						destroyRight: $blank(DestroyRightService::class),
						clock: $blank(RetentionClockService::class),
						destruction: $blank(DestructionServices::class)
					)
				),
				access: new DeletedAccess(authorizer: $this->authorizer, renderObject: $this->render, userSession: $this->userSession)
			),
			request: $request
		);
	}

	/**
	 * An object with this uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		return $object;
	}

	/**
	 * Without filters the list filter is unbounded; destroyed rows need deletedSince.
	 *
	 * @return void
	 */
	public function testListFilter(): void {
		$this->assertInstanceOf(DeletedFilter::class, $this->listing()->listFilter(scoped: true));
		$refusal = $this->listing(['_includeDestroyed' => 'TRUE'])->listFilter(scoped: true);
		$this->assertSame(400, $refusal->getStatus());
		$this->assertSame('deletedSince', $refusal->getData()['parameter']);
		$bounded = $this->listing(['_includeDestroyed' => '1', 'deletedSince' => '2026-12-01'])->listFilter(scoped: true);
		$this->assertInstanceOf(DeletedFilter::class, $bounded);
		$this->assertSame(400, $this->listing(['deletedSince' => 'soon'])->listFilter(scoped: true)->getStatus());
	}

	/**
	 * A page renders rows with their deletion window, redacts write-only fields, and paginates.
	 *
	 * @return void
	 */
	public function testAPageOfDeletedObjects(): void {
		$filter = new DeletedFilter();
		$a      = $this->object('a');
		$b      = $this->object('b');
		$schema = new Schema();
		$this->objects->expects($this->once())->method('findDeletedPageAcrossAllMagicTables')
			->with(
				$this->callback(static fn (ListQuery $page): bool => $page->limit === 10 && $page->offset === 20),
				['rbac' => false, 'multitenancy' => false],
				$filter
			)->willReturn(['objects' => [5 => $a, 9 => $b], 'total' => 25]);
		$this->render->expects($this->once())->method('redactWriteOnlyFromRows')->with([$a, $b], false);
		$this->authorizer->method('resolveSchema')->willReturn($schema);
		$window = new DeletionWindow(
			destroyableFrom: new DateTimeImmutable('2027-01-01T00:00:00+00:00'),
			daysRemaining: 11,
			retention: new DeletionRetention(days: 30, source: 'schema'),
			deletedAt: new DateTimeImmutable('2026-12-02T00:00:00+00:00')
		);
		$this->windows->method('windowOf')->willReturnCallback(
			static fn (DeletionWindowQuery $query): ?DeletionWindow => ($query->object->getUuid() === 'a' && $query->schema === $schema) ? $window : null
		);
		$this->authorizer->method('isCurrentUserAdmin')->willReturn(true);
		$page = $this->listing()->listing(['limit' => 10, 'offset' => 20, 'page' => 3], $filter);
		$this->assertSame(25, $page['total']);
		$this->assertSame([3, 3.0, 10, 20], [$page['page'], $page['pages'], $page['limit'], $page['offset']]);
		$this->assertSame($window->toArray(), $page['results'][0]['deletionWindow']);
		$this->assertNull($page['results'][1]['deletionWindow']);
		$this->assertArrayNotHasKey('destroyedCoverageFrom', $page);
	}

	/**
	 * Without a limit there is one page, and page defaults to 1.
	 *
	 * @return void
	 */
	public function testAnUnlimitedPage(): void {
		$this->objects->method('findDeletedPageAcrossAllMagicTables')->willReturn(['objects' => [], 'total' => 7]);
		$this->authorizer->method('isCurrentUserAdmin')->willReturn(false);
		$page = $this->listing()->listing(['limit' => null, 'offset' => null], new DeletedFilter());
		$this->assertSame([1, 1, null, null], [$page['page'], $page['pages'], $page['limit'], $page['offset']]);
	}

	/**
	 * The register and schema buckets of the walk reach the answer, empty when the mapper has none.
	 *
	 * @return void
	 */
	public function testTheRegisterAndSchemaBucketsReachTheAnswer(): void {
		$facets = ['register' => [['value' => '5', 'count' => 2]], 'schema' => [['value' => '9', 'count' => 2]]];
		$this->objects->method('findDeletedPageAcrossAllMagicTables')->willReturnOnConsecutiveCalls(
			['objects' => [], 'total' => 2, 'facets' => $facets],
			['objects' => [], 'total' => 0]
		);
		$this->authorizer->method('isCurrentUserAdmin')->willReturn(true);

		$this->assertSame($facets, $this->listing()->listing(['limit' => 10, 'offset' => 0], new DeletedFilter())['facets']);
		$this->assertSame(['register' => [], 'schema' => [], 'deletedBy' => []], $this->listing()->listing(['limit' => 10, 'offset' => 0], new DeletedFilter())['facets']);
	}

	/**
	 * With destroyed rows, the tombstone count is added and their coverage reported, scoped to the user.
	 *
	 * @return void
	 */
	public function testDestroyedTombstonesAreAdded(): void {
		$filter = new DeletedFilter(deletedSince: new DateTimeImmutable('2026-12-01T00:00:00+00:00'));
		$this->objects->method('findDeletedPageAcrossAllMagicTables')->willReturn(['objects' => [], 'total' => 3]);
		$this->audit->method('findDestructions')->willReturn([]);
		$this->authorizer->method('readableDestructionRecords')->willReturn([]);
		$this->audit->method('oldestDestruction')->willReturn(new DateTimeImmutable('2026-11-01T00:00:00+00:00'));
		$this->audit->expects($this->once())->method('countDestructions')->willReturnCallback(
			function (DestructionQuery $query): int {
				$this->assertSame('alice', $query->actor);
				return 2;
			}
		);
		$this->authorizer->method('isCurrentUserAdmin')->willReturn(false);
		$page = $this->listing(['_includeDestroyed' => true])->listing(['limit' => 10, 'offset' => 0], $filter);
		$this->assertSame(5, $page['total']);
		$this->assertSame('2026-11-01T00:00:00+00:00', $page['destroyedCoverageFrom']);
	}

	/**
	 * An unscoped (admin) listing queries tombstones without an actor.
	 *
	 * @return void
	 */
	public function testAnAdminSeesEveryTombstone(): void {
		$filter = new DeletedFilter(deletedSince: new DateTimeImmutable('2026-12-01T00:00:00+00:00'));
		$this->objects->method('findDeletedPageAcrossAllMagicTables')->willReturn(['objects' => [], 'total' => 0]);
		$this->authorizer->method('readableDestructionRecords')->willReturn([]);
		$actors = [];
		$this->audit->method('countDestructions')->willReturnCallback(
			static function (DestructionQuery $query) use (&$actors): int {
				$actors[] = $query->actor;
				return 0;
			}
		);
		$this->authorizer->method('isCurrentUserAdmin')->willReturn(true);
		$this->listing(['_includeDestroyed' => 1])->listing(['limit' => 10, 'offset' => 0], $filter);
		$this->assertSame([null], $actors);
	}
}
