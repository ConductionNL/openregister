<?php

/**
 * The deleted list's register, schema and deletedSince filters (incremental-sync-for-api-consumers REQ-SYNC-002).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Controller\DeletedController;
use OCA\OpenRegister\Controller\Support\DeletedAccess;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedStore;
use OCA\OpenRegister\Controller\Support\DeletedStoreMappers;
use OCA\OpenRegister\Controller\Support\DeletedStoreObjects;
use OCA\OpenRegister\Controller\Support\DeletedStoreTrail;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\DestructionQuery;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizer;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionRecorder;
use OCA\OpenRegister\Service\Deletion\DestructionScopeService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Rbac\CallerContext;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DeletedControllerSyncFilterTest extends TestCase {

	/**
	 * The request's query parameters.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * Arguments of every listing and count call.
	 *
	 * @var array{list: array<int, array<string, mixed>>, count: array<int, array<string, mixed>>}
	 */
	private array $calls = ['list' => [], 'count' => []];

	private MagicMapper&MockObject $objects;
	private RegisterMapper&MockObject $registers;
	private SchemaMapper&MockObject $schemas;
	private IGroupManager&MockObject $groups;
	private AuditTrailMapper&MockObject $audit;

	/** Whether the store is wired with a schema mapper. */
	private bool $withSchemaMapper = true;

	protected function setUp(): void {
		$this->objects = $this->createMock(MagicMapper::class);
		// The trash list reads its page and total in one walk; here that walk answers what this test's
		// list and count stubs answer, so their expectations still describe the one walk.
		$this->objects->method('findDeletedPageAcrossAllMagicTables')->willReturnCallback(
			fn (ListQuery $page, array $access = [], $filter = null): array => [
				'objects' => $this->objects->findDeletedAcross($page, ($access['rbac'] ?? true), ($access['multitenancy'] ?? true), $filter),
				'total'   => $this->objects->countDeletedAcrossAllMagicTables(($access['rbac'] ?? true), ($access['multitenancy'] ?? true), $filter),
			]
		);
		$this->objects->method('findDeletedAcross')->willReturnCallback(
			function (...$args): array {
				$this->calls['list'][] = $args;
				return [];
			}
		);
		$this->objects->method('countDeletedAcrossAllMagicTables')->willReturnCallback(
			function (...$args): int {
				$this->calls['count'][] = $args;
				return 2;
			}
		);

		$this->registers = $this->createMock(RegisterMapper::class);
		$this->registers->method('find')->willReturnCallback(
			static function (string|int $id): Register {
				if ($id !== 'school' && $id !== '3') {
					throw new DoesNotExistException('no register');
				}

				$register = new Register();
				$register->setId(3);
				return $register;
			}
		);

		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->schemas->method('find')->willReturnCallback(
			static function (string|int $id): Schema {
				if ($id !== 'lesson') {
					throw new DoesNotExistException('no schema');
				}

				$schema = new Schema();
				$schema->setId(7);
				return $schema;
			}
		);

		$this->groups = $this->createMock(IGroupManager::class);
		$this->audit = $this->createMock(AuditTrailMapper::class);
	}

	/**
	 * The controller over the current params, signed in.
	 *
	 * @param bool $admin Whether the caller is an administrator.
	 *
	 * @return DeletedController
	 */
	private function controller(bool $admin = true): DeletedController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturnCallback(fn (): array => $this->params);
		$request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default));

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->groups->method('isAdmin')->willReturn($admin);

		$deletion = new DeletionServiceBundle(
			$this->createMock(DeletionWindowService::class),
			$this->createMock(DestroyRightService::class),
			$this->createMock(RetentionClockService::class),
			new DestructionServices($this->createMock(DestructionScopeService::class), $this->createMock(DestructionRecorder::class), $this->createMock(\OCA\OpenRegister\Service\Deletion\DestroyRightService::class), $this->createMock(\OCA\OpenRegister\Service\Deletion\RetentionClockService::class)),
		);

		return new DeletedController(
			$request,
			new DeletedControllerServices(
				store: new DeletedStore(
					mappers: new DeletedStoreMappers(
						objects: new DeletedStoreObjects(
							objectEntityMapper: $this->objects,
							registerMapper: $this->registers
						),
						trail: new DeletedStoreTrail(
							auditTrailMapper: $this->audit,
							schemaMapper: ($this->withSchemaMapper === true ? $this->schemas : null)
						)
					),
					deletion: $deletion
				),
				access: new DeletedAccess(
					authorizer: new DeletedObjectAuthorizer(
						$this->createMock(SchemaMapper::class),
						new CallerContext($session, $this->groups),
						$this->createMock(PermissionHandler::class)
					),
					renderObject: $this->createMock(RenderObject::class),
					userSession: $session,
				),
			)
		);
	}

	/**
	 * The filter a call carried.
	 *
	 * @param array<int|string, mixed> $args The call's arguments.
	 *
	 * @return DeletedFilter|null
	 */
	private static function filterOf(array $args): ?DeletedFilter {
		foreach ($args as $arg) {
			if ($arg instanceof DeletedFilter) {
				return $arg;
			}
		}

		return null;
	}

	public function testOneSchemasDeletionsSinceAMomentAreAskedForAndCountedAlike(): void {
		$this->params = ['schema' => 'lesson', 'register' => 'school', 'deletedSince' => '2026-10-05T00:00:00+00:00'];

		$response = $this->controller()->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(2, $response->getData()['total']);

		$listed = self::filterOf($this->calls['list'][0]);
		$counted = self::filterOf($this->calls['count'][0]);
		$this->assertSame($listed, $counted);
		$this->assertSame(3, $listed->registerId);
		$this->assertSame(7, $listed->schemaId);
		$this->assertEquals(new DateTimeImmutable('2026-10-05T00:00:00+00:00'), $listed->deletedSince);
	}

	public function testWithoutFiltersTheWholeBinIsReadAsBefore(): void {
		$this->controller()->index();

		$filter = self::filterOf($this->calls['list'][0]);
		$this->assertNull($filter->registerId);
		$this->assertNull($filter->schemaId);
		$this->assertNull($filter->deletedSince);
	}

	/**
	 * @spec openspec/specs/incremental-sync/spec.md#scenario-a-malformed-date-is-refused
	 */
	public function testAMalformedDeletedSinceIsRefusedByName(): void {
		foreach (['yesterday', '2026-13-45T00:00:00Z', '05-10-2026', ['2026-10-05']] as $since) {
			$this->params = ['deletedSince' => $since];

			$response = $this->controller()->index();

			$this->assertSame(400, $response->getStatus());
			$this->assertSame('deletedSince', $response->getData()['parameter']);
			$this->assertStringContainsString('deletedSince', $response->getData()['error']);
		}

		$this->assertSame([], $this->calls['list']);
		$this->assertSame([], $this->calls['count']);
	}

	public function testADateThatDoesNotExistIsRefusedNotRolledOver(): void {
		// 31 February parses, with a warning, as 3 March; a sync from it would silently skip three days.
		$this->params = ['deletedSince' => '2026-02-31'];

		$response = $this->controller()->index();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('deletedSince', $response->getData()['parameter']);
		$this->assertSame([], $this->calls['list']);
	}

	/**
	 * @spec openspec/specs/incremental-sync/spec.md#scenario-an-unknown-schema-is-refused
	 */
	public function testAnUnknownSchemaOrRegisterIsNotFound(): void {
		foreach ([['schema' => 'does-not-exist'], ['register' => 'nowhere']] as $params) {
			$this->params = $params;

			$response = $this->controller()->index();

			$this->assertSame(404, $response->getStatus());
			$this->assertSame(array_key_first($params), $response->getData()['parameter']);
		}

		$this->assertSame([], $this->calls['list']);
	}

	/**
	 * A filter sent as a list (`?register[]=school`) names no register: 404 naming it, nothing looked up or listed.
	 */
	public function testAFilterSentAsAListIsNotFound(): void {
		$this->registers = $this->createMock(RegisterMapper::class);
		$this->registers->expects($this->never())->method('find');
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->schemas->expects($this->never())->method('find');

		foreach ([['register' => ['school']], ['schema' => ['lesson', 'course']]] as $params) {
			$this->params = $params;

			$response = $this->controller()->index();

			$this->assertSame(404, $response->getStatus());
			$this->assertSame(['error' => 'Unknown ' . array_key_first($params), 'parameter' => array_key_first($params)], $response->getData());
		}

		$this->assertSame([], $this->calls['list']);
	}

	public function testANonAdminResolvesTheFilterInTheirOwnScope(): void {
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->schemas->expects($this->once())->method('find')
			->with('lesson', [], true, true)
			->willThrowException(new DoesNotExistException('not visible'));
		$this->params = ['schema' => 'lesson'];

		$response = $this->controller(admin: false)->index();

		$this->assertSame(404, $response->getStatus());
	}

	/**
	 * REQ-SYNC-004 / task 4.2: a write committed while the list read runs is at or after the watermark.
	 *
	 * The listing stub writes an object mid-query and then keeps the query
	 * running past the next second, so a watermark taken after the query
	 * instead of before it would land later than that write.
	 */
	public function testTheWatermarkIsNotLaterThanAWriteDuringTheRead(): void {
		$written = null;
		$this->objects = $this->createMock(MagicMapper::class);
		// The trash list reads its page and total in one walk; here that walk answers what this test's
		// list and count stubs answer, so their expectations still describe the one walk.
		$this->objects->method('findDeletedPageAcrossAllMagicTables')->willReturnCallback(
			fn (ListQuery $page, array $access = [], $filter = null): array => [
				'objects' => $this->objects->findDeletedAcross($page, ($access['rbac'] ?? true), ($access['multitenancy'] ?? true), $filter),
				'total'   => $this->objects->countDeletedAcrossAllMagicTables(($access['rbac'] ?? true), ($access['multitenancy'] ?? true), $filter),
			]
		);
		$this->objects->method('findDeletedAcross')->willReturnCallback(
			static function () use (&$written): array {
				$written = new DateTimeImmutable('now');
				usleep(1100000);
				return [];
			}
		);
		$this->objects->method('countDeletedAcrossAllMagicTables')->willReturn(0);

		$response = $this->controller()->index();

		$watermark = $response->getData()['syncWatermark'];
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $watermark);
		$this->assertLessThanOrEqual($written->getTimestamp(), (new DateTimeImmutable($watermark))->getTimestamp());
	}

	public function testARefusalCarriesNoWatermark(): void {
		$this->params = ['deletedSince' => 'yesterday'];

		$response = $this->controller()->index();

		$this->assertSame(400, $response->getStatus());
		$this->assertArrayNotHasKey('syncWatermark', $response->getData());
	}
	/**
	 * @spec openspec/specs/incremental-sync/spec.md#scenario-an-unbounded-destroyed-scan-is-refused
	 */
	public function testDestroyedTombstonesWithoutDeletedSinceAreRefusedByName(): void {
		$this->params = ['_includeDestroyed' => 'true'];
		$this->audit->expects($this->never())->method('findDestructions');

		$response = $this->controller()->index();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('deletedSince', $response->getData()['parameter']);
		$this->assertStringContainsString('deletedSince', $response->getData()['error']);
		$this->assertSame([], $this->calls['list']);
	}

	public function testDestroyedTombstonesFollowTheBinRowsWithinTheCallersOwnRecords(): void {
		$this->params = ['_includeDestroyed' => 'true', 'schema' => 'lesson', 'deletedSince' => '2026-10-02T00:00:00+00:00'];

		$mine = new AuditTrail();
		$mine->setObjectUuid('gone-1');
		$mine->setRegister(3);
		$mine->setSchema(7);
		$mine->setUser('alice');
		$mine->setCreated(new DateTime('2026-10-04 09:12:00', new DateTimeZone('UTC')));
		$mine->setChanged(['name' => 'Jansen']);

		$theirs = new AuditTrail();
		$theirs->setObjectUuid('gone-2');
		$theirs->setUser('bob');

		$asked = [];
		$this->audit->method('findDestructions')->willReturnCallback(
			static function (DestructionQuery $query) use (&$asked, $mine, $theirs): array {
				$asked[] = $query;
				return [$mine, $theirs];
			}
		);
		$this->audit->method('countDestructions')->willReturn(1);
		$this->audit->method('oldestDestruction')->willReturn(new DateTimeImmutable('2026-09-01T00:00:00+00:00'));

		$response = $this->controller(admin: false)->index();

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(
			[['id' => 'gone-1', 'register' => 3, 'schema' => 7, 'destroyedAt' => '2026-10-04T09:12:00+00:00', 'tombstone' => true]],
			$data['results']
		);
		$this->assertSame(3, $data['total']);
		$this->assertSame('2026-09-01T00:00:00+00:00', $data['destroyedCoverageFrom']);
		$this->assertSame('alice', $asked[0]->actor);
		$this->assertSame(7, $asked[0]->schemaId);
		$this->assertEquals(new DateTimeImmutable('2026-10-02T00:00:00+00:00'), $asked[0]->since);
	}

	public function testAnAdministratorReadsEveryDestructionAndWithoutTheFlagNoneIsRead(): void {
		$this->params = ['_includeDestroyed' => '1', 'deletedSince' => '2026-10-02T00:00:00+00:00'];
		$asked = [];
		$this->audit->method('findDestructions')->willReturnCallback(
			static function (DestructionQuery $query) use (&$asked): array {
				$asked[] = $query;
				return [];
			}
		);

		$this->controller()->index();
		$this->assertCount(1, $asked);
		$this->assertNull($asked[0]->actor);

		$this->params = ['deletedSince' => '2026-10-02T00:00:00+00:00'];
		$response = $this->controller()->index();
		$this->assertCount(1, $asked);
		$this->assertArrayNotHasKey('destroyedCoverageFrom', $response->getData());
	}

	public function testWithoutASchemaMapperASchemaFilterIsNotFoundAndNothingIsListed(): void {
		$this->withSchemaMapper = false;
		$this->params = ['schema' => 'lesson'];

		$response = $this->controller()->index();

		$this->assertSame([404, ['error' => 'Unknown schema', 'parameter' => 'schema']], [$response->getStatus(), $response->getData()]);
		$this->assertSame([], $this->calls['list']);
	}
}
