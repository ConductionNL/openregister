<?php

/**
 * DeletedPurge: the refusals of a permanent delete and the bulk purge count.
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
 * @spec exclude Unit test of the trash bin purge pipeline.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\DeletedAccess;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedPurge;
use OCA\OpenRegister\Controller\Support\DeletedStore;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use OCA\OpenRegister\Service\Deletion\DeletionRetention;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindow;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Object\RenderObjectInterface;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for DeletedPurge.
 */
class DeletedPurgeTest extends TestCase {

	/**
	 * The object mapper.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $objects;

	/**
	 * The deleted-object authorizer.
	 *
	 * @var DeletedObjectAuthorizerInterface&MockObject
	 */
	private DeletedObjectAuthorizerInterface&MockObject $authorizer;

	/**
	 * The destroy right.
	 *
	 * @var DestroyRightService&MockObject
	 */
	private DestroyRightService&MockObject $right;

	/**
	 * The retention clock.
	 *
	 * @var RetentionClockService&MockObject
	 */
	private RetentionClockService&MockObject $clock;

	/**
	 * The recovery window.
	 *
	 * @var DeletionWindowService&MockObject
	 */
	private DeletionWindowService&MockObject $window;

	/**
	 * Mock the mapper, the authorizer and the three refusing services; by default none refuses.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects    = $this->createMock(MagicMapperInterface::class);
		$this->authorizer = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$this->right      = $this->createMock(DestroyRightService::class);
		$this->clock      = $this->createMock(RetentionClockService::class);
		$this->window     = $this->createMock(DeletionWindowService::class);
	}

	/**
	 * The purge pipeline over the mocks and these request parameters.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return DeletedPurge
	 */
	private function purge(array $params=[]): DeletedPurge {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => array_key_exists($key, $params) ? $params[$key] : $default
		);
		return new DeletedPurge(
			services: new DeletedControllerServices(
				store: new DeletedStore(
					objectEntityMapper: $this->objects,
					registerMapper: $this->createMock(RegisterMapperInterface::class),
					auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
					deletion: new DeletionServiceBundle(
						window: $this->window,
						destroyRight: $this->right,
						clock: $this->clock,
						destruction: (new ReflectionClass(DestructionServices::class))->newInstanceWithoutConstructor(),
						cascadeRestore: null
					)
				),
				access: new DeletedAccess(
					authorizer: $this->authorizer,
					renderObject: $this->createMock(RenderObjectInterface::class),
					userSession: $this->createMock(IUserSession::class)
				)
			),
			request: $request
		);
	}

	/**
	 * An object with this uuid, soft-deleted unless said otherwise.
	 *
	 * @param string $uuid    The uuid.
	 * @param bool   $deleted Whether it is in the trash.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, bool $deleted=true): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		if ($deleted === true) {
			$object->setDeleted(['deleted' => '2026-01-01T00:00:00+00:00', 'deletedBy' => 'admin']);
		}
		return $object;
	}

	/**
	 * A recovery window that is still open.
	 *
	 * @return DeletionWindow
	 */
	private static function openWindow(): DeletionWindow {
		return new DeletionWindow(
			destroyableFrom: new DateTimeImmutable('+10 days'),
			daysRemaining: 10,
			retention: new DeletionRetention(days: 30, source: 'default'),
			deletedAt: new DateTimeImmutable('-20 days')
		);
	}

	/**
	 * A live object is refused with 400 before any destruction rule runs.
	 *
	 * @return void
	 */
	public function testALiveObjectIsNotPurged(): void {
		$this->right->expects($this->never())->method('refusalFor');
		$response = $this->purge()->destroyFound($this->object('o-1', deleted: false));
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Object is not deleted'], $response->getData());
	}

	/**
	 * A missing destroy right refuses with the refusal's status and body, before the clock is asked.
	 *
	 * @return void
	 */
	public function testTheDestroyRightRefusesFirst(): void {
		$this->right->method('refusalFor')->willReturn(new DestructionRefusedException(rule: 'destroy-right-missing', reason: 'No right.'));
		$this->clock->expects($this->never())->method('refusalFor');
		$this->objects->expects($this->never())->method('delete');
		$response = $this->purge()->destroyFound($this->object('o-1'));
		$this->assertSame(403, $response->getStatus());
		$this->assertSame('destroy-right-missing', $response->getData()['rule']);
		$this->assertSame('No right.', $response->getData()['message']);
	}

	/**
	 * A running retention clock refuses with its own status.
	 *
	 * @return void
	 */
	public function testTheRetentionClockRefuses(): void {
		$this->clock->method('refusalFor')->willReturn(new DestructionRefusedException(rule: 'retention-running', reason: 'Kept.', statusCode: 409));
		$this->objects->expects($this->never())->method('delete');
		$response = $this->purge()->destroyFound($this->object('o-1'));
		$this->assertSame(409, $response->getStatus());
		$this->assertSame('retention-running', $response->getData()['rule']);
	}

	/**
	 * An open recovery window refuses with 409 and names when the object becomes destroyable.
	 *
	 * @return void
	 */
	public function testAnOpenWindowRefusesWithoutForce(): void {
		$window = self::openWindow();
		$this->window->method('windowOf')->willReturn($window);
		$this->objects->expects($this->never())->method('delete');
		$response = $this->purge()->destroyFound($this->object('o-1'));
		$this->assertSame(409, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('DESTRUCTION_REFUSED', $data['error']);
		$this->assertSame('recovery-window-open', $data['rule']);
		$this->assertStringContainsString($window->destroyableFrom()->format('Y-m-d'), $data['message']);
		$this->assertSame($window->toArray(), $data['deletionWindow']);
	}

	/**
	 * A refusal answers with its own status code and response body.
	 *
	 * @return void
	 */
	public function testARefusalIsAnsweredAsItDescribesItself(): void {
		$refusal  = new DestructionRefusedException(rule: 'legal-hold', reason: 'On hold.', statusCode: 423, context: ['hold' => 'h-1']);
		$response = $this->purge()->destructionRefused($refusal);
		$this->assertSame(423, $response->getStatus());
		$this->assertSame($refusal->toResponseBody(), $response->getData());
	}

	/**
	 * The full deleted row is read across tables, deleted rows included.
	 *
	 * @return void
	 */
	public function testTheFullDeletedRowIncludesDeletedRows(): void {
		$row = $this->object('o-1');
		$this->objects->expects($this->once())->method('find')
			->with('o-1', null, null, true)
			->willReturn($row);
		$this->assertSame($row, $this->purge()->fullDeletedRow('o-1'));
	}

	/**
	 * The bulk purge counts only objects the user may delete and that purge; a failing read counts as not purged.
	 *
	 * @return void
	 */
	public function testTheBulkPurgeCountsOnlyPurgedObjects(): void {
		$this->objects->method('find')->willReturnCallback(
			function (string $uuid): ObjectEntity {
				if ($uuid === 'gone') {
					throw new RuntimeException('read failed');
				}
				return $this->object($uuid);
			}
		);
		$this->authorizer->method('userMayActOnDeletedObject')->willReturnCallback(
			static fn (ObjectEntity $object, string $action): bool => $object->getUuid() !== 'forbidden' && $action === 'delete'
		);
		$this->right->method('refusalFor')->willReturn(new DestructionRefusedException(rule: 'destroy-right-missing', reason: 'No right.'));
		$count = $this->purge()->destroyEach([$this->object('forbidden'), $this->object('gone'), $this->object('refused')]);
		$this->assertSame(0, $count);
	}
}
