<?php

/**
 * A permanent destruction is refused by the destroy right, the retention clocks
 * and an unrecordable record, and nothing is deleted when it is.
 *
 * Destroying is a right, not an admin check: even an administrator is refused
 * with the rule named when the right says no. A hold or a clock that forbids
 * the destruction refuses it. And because the record is written before the
 * object goes, a destruction whose record cannot be written does not happen.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\DeletedController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizer;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionRecorder;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\DestructionScopeService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Rbac\CallerContext;
use OCA\OpenRegister\Tests\Unit\Controller\Support\DeletedControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Exception\RefusalAnswer;

/**
 * Destroy refusals on DeletedController::destroy().
 */
#[CoversClass(\OCA\OpenRegister\Controller\DeletedController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionServiceBundle::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DestructionServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DestructionRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RuleRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\CallerContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DeletedAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DeletedControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DeletedStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PurgeRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionWindowQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\RecordDestructionCommand::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DeletedControllerDestroyRefusalsTest extends TestCase {

	/**
	 * The object store, mocked.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper&MockObject $objectMapper;

	/**
	 * The destroy right, mocked.
	 *
	 * @var DestroyRightService&MockObject
	 */
	private DestroyRightService&MockObject $destroyRight;

	/**
	 * The retention clocks, mocked.
	 *
	 * @var RetentionClockService&MockObject
	 */
	private RetentionClockService&MockObject $clock;

	/**
	 * The destruction recorder, mocked.
	 *
	 * @var DestructionRecorder&MockObject
	 */
	private DestructionRecorder&MockObject $recorder;

	/**
	 * The controller under test.
	 *
	 * @var DeletedController
	 */
	private DeletedController $controller;

	/**
	 * Build the controller with an administrator signed in and one trashed, non-archival object.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->destroyRight = $this->createMock(DestroyRightService::class);
		$this->clock        = $this->createMock(RetentionClockService::class);
		$this->recorder     = $this->createMock(DestructionRecorder::class);
		$schemaMapper       = $this->createMock(SchemaMapper::class);
		$userSession        = $this->createMock(IUserSession::class);
		$groupManager       = $this->createMock(IGroupManager::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession->method('getUser')->willReturn($user);
		$groupManager->method('isAdmin')->willReturn(true);

		$schema = new Schema();
		$schema->setSlug('melding');
		$schema->setConfiguration([]);
		$schemaMapper->method('find')->willReturn($schema);

		$object = new ObjectEntity();
		$object->setUuid('trash-1');
		$object->setSchema('172');
		$object->setDeleted(['deleted' => '2026-01-01T00:00:00+00:00', 'deletedBy' => 'admin']);
		$this->objectMapper->method('find')->willReturn($object);

		$this->controller = DeletedControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->objectMapper,
			$this->createMock(RegisterMapper::class),
			$userSession,
			$this->createMock(AuditTrailMapper::class),
			new DeletionServiceBundle(
				$this->createMock(DeletionWindowService::class),
				$this->destroyRight,
				$this->clock,
				new DestructionServices($this->createMock(DestructionScopeService::class), $this->recorder, $this->createMock(\OCA\OpenRegister\Service\Deletion\DestroyRightService::class), $this->createMock(\OCA\OpenRegister\Service\Deletion\RetentionClockService::class)),
			),
			new DeletedObjectAuthorizer($schemaMapper, new CallerContext($userSession, $groupManager), $this->createMock(PermissionHandler::class)),
			$this->createMock(RenderObject::class)
		);
	}//end setUp()

	/**
	 * A destroy right that refuses stops an administrator too, with the rule named, before any record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-destruction-is-a-named-right-and-a-recorded-act-req-dwd-002
	 */
	public function testTheDestroyRightRefusesAnAdministrator(): void {
		$this->destroyRight->method('refusalFor')->willReturn(
			new DestructionRefusedException(
				rule: 'destroy-right-missing',
				reason: 'No destroy right on this schema.',
				answer: new RefusalAnswer(statusCode: 403)
			)
		);
		$this->clock->expects($this->never())->method('refusalFor');
		$this->recorder->expects($this->never())->method('recordDestruction');
		$this->objectMapper->expects($this->never())->method('delete');

		$response = DeletedControllerFactory::destructionOf($this->controller)->destroy('trash-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('destroy-right-missing', $response->getData()['rule']);
	}//end testTheDestroyRightRefusesAnAdministrator()

	/**
	 * A hold or a clock that forbids the destruction refuses it with its own status.
	 *
	 * @return void
	 */
	public function testAClockThatForbidsTheDestructionRefusesIt(): void {
		$this->clock->method('refusalFor')->willReturn(
			new DestructionRefusedException(
				rule: 'legal-hold',
				reason: 'Held.',
				answer: new RefusalAnswer(statusCode: 423)
			)
		);
		$this->recorder->expects($this->never())->method('recordDestruction');
		$this->objectMapper->expects($this->never())->method('delete');

		$response = DeletedControllerFactory::destructionOf($this->controller)->destroy('trash-1');

		$this->assertSame(423, $response->getStatus());
		$this->assertSame('legal-hold', $response->getData()['rule']);
		$this->assertSame('Held.', $response->getData()['message']);
	}//end testAClockThatForbidsTheDestructionRefusesIt()

	/**
	 * A destruction whose record cannot be written does not happen.
	 *
	 * @return void
	 */
	public function testADestructionThatCannotBeRecordedDoesNotHappen(): void {
		$this->recorder->method('recordDestruction')->willThrowException(
			new DestructionRefusedException(
				rule: 'destruction-unrecordable',
				reason: 'The record could not be written.',
				answer: new RefusalAnswer(statusCode: 503)
			)
		);
		$this->objectMapper->expects($this->never())->method('delete');

		$response = DeletedControllerFactory::destructionOf($this->controller)->destroy('trash-1');

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('destruction-unrecordable', $response->getData()['rule']);
	}//end testADestructionThatCannotBeRecordedDoesNotHappen()

	/**
	 * With the right, no clock against it and a record written, the object is destroyed.
	 *
	 * @return void
	 */
	public function testAnUnrefusedDestructionIsRecordedThenCarriedOut(): void {
		$order = [];
		$this->recorder->method('recordDestruction')->willReturnCallback(
			static function () use (&$order): array {
				$order[] = 'record';
				return ['id' => 1];
			}
		);
		$this->objectMapper->method('delete')->willReturnCallback(
			static function (ObjectEntity $object) use (&$order): ObjectEntity {
				$order[] = 'delete';
				return $object;
			}
		);

		$response = DeletedControllerFactory::destructionOf($this->controller)->destroy('trash-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['record', 'delete'], $order);
		$this->assertSame(['id' => 1], $response->getData()['destruction']);
	}//end testAnUnrefusedDestructionIsRecordedThenCarriedOut()
}//end class
