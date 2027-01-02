<?php

/**
 * The edges of the trash previews and the destruction record.
 *
 * Covers the answers DeletedController gives around the happy paths other
 * tests pin: a caller without a session, an object that is gone, a lookup
 * that fails, an instance without a cascade-restore service, a destroy right
 * that refuses before the preview, and a failing destruction-record read.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\DeletedController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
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
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\OpenRegister\Exception\RefusalAnswer;

/**
 * Restore preview, destruction preview and destruction record edges.
 */
#[CoversClass(\OCA\OpenRegister\Controller\DeletedController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DeletedControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionServiceBundle::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DestructionServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DestructionRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RuleRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\CallerContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DeletedAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DeletedStore::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DeletedControllerPreviewEdgesTest extends TestCase {

	/**
	 * The object store, mocked.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper&MockObject $objectMapper;

	/**
	 * The session, mocked.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The group manager, mocked.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * The audit trail, mocked.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper&MockObject $auditTrailMapper;

	/**
	 * The destroy right, mocked.
	 *
	 * @var DestroyRightService&MockObject
	 */
	private DestroyRightService&MockObject $destroyRight;

	/**
	 * The destruction scope, mocked.
	 *
	 * @var DestructionScopeService&MockObject
	 */
	private DestructionScopeService&MockObject $scope;

	/**
	 * The controller under test.
	 *
	 * @var DeletedController
	 */
	private DeletedController $controller;

	/**
	 * Build the controller over mocked collaborators, without a cascade-restore service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objectMapper     = $this->createMock(MagicMapper::class);
		$this->userSession      = $this->createMock(IUserSession::class);
		$this->groupManager     = $this->createMock(IGroupManager::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->destroyRight     = $this->createMock(DestroyRightService::class);
		$this->scope            = $this->createMock(DestructionScopeService::class);

		$deletion = new DeletionServiceBundle(
			$this->createMock(DeletionWindowService::class),
			$this->destroyRight,
			$this->createMock(RetentionClockService::class),
			new DestructionServices($this->scope, $this->createMock(DestructionRecorder::class), $this->createMock(\OCA\OpenRegister\Service\Deletion\DestroyRightService::class), $this->createMock(\OCA\OpenRegister\Service\Deletion\RetentionClockService::class)),
		);

		$authorizer = new DeletedObjectAuthorizer(
			$this->createMock(SchemaMapper::class),
			new CallerContext($this->userSession, $this->groupManager),
			$this->createMock(PermissionHandler::class),
		);

		$this->controller = DeletedControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->objectMapper,
			$this->createMock(RegisterMapper::class),
			$this->userSession,
			$this->auditTrailMapper,
			$deletion,
			$authorizer,
			$this->createMock(RenderObject::class)
		);
	}//end setUp()

	/**
	 * Sign in an administrator.
	 *
	 * @return void
	 */
	private function signInAdmin(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(true);
	}//end signInAdmin()

	/**
	 * A soft-deleted object.
	 *
	 * @return ObjectEntity
	 */
	private function deletedObject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('11111111-2222-3333-4444-555555555555');
		$object->setDeleted(['deletedBy' => 'admin', 'deleted' => '2026-12-01T10:00:00+00:00']);

		return $object;
	}//end deletedObject()

	/**
	 * Without a session, every preview and the record answer 401 without reading.
	 *
	 * @return void
	 */
	public function testWithoutASessionEveryPreviewAnswers401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->objectMapper->expects($this->never())->method('find');
		$this->auditTrailMapper->expects($this->never())->method('findObjectActions');

		foreach ([
			$this->controller->restorePreview(id: 'x'),
			DeletedControllerFactory::destructionOf($this->controller)->destructionPreview(id: 'x'),
			DeletedControllerFactory::destructionOf($this->controller)->destructionRecord(id: 'x'),
		] as $response) {
			$this->assertSame(401, $response->getStatus());
			$this->assertSame(['error' => 'Not authenticated'], $response->getData());
		}
	}//end testWithoutASessionEveryPreviewAnswers401()

	/**
	 * Without a cascade-restore service the preview names the root and says the cascade is unknown.
	 *
	 * @return void
	 */
	public function testRestorePreviewWithoutCascadeServiceSaysTheCascadeIsUnknown(): void {
		$this->signInAdmin();
		$this->objectMapper->method('find')->willReturn($this->deletedObject());

		$response = $this->controller->restorePreview(id: '11111111-2222-3333-4444-555555555555');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['root' => '11111111-2222-3333-4444-555555555555', 'cascadeKnown' => false],
			$response->getData()
		);
	}//end testRestorePreviewWithoutCascadeServiceSaysTheCascadeIsUnknown()

	/**
	 * A restore preview of an object that is not there answers 404.
	 *
	 * @return void
	 */
	public function testRestorePreviewOfAMissingObjectAnswers404(): void {
		$this->signInAdmin();
		$this->objectMapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$response = $this->controller->restorePreview(id: 'missing');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}//end testRestorePreviewOfAMissingObjectAnswers404()

	/**
	 * A failing lookup during a restore preview answers 500 naming the failure.
	 *
	 * @return void
	 */
	public function testRestorePreviewOfAFailingLookupAnswers500(): void {
		$this->signInAdmin();
		$this->objectMapper->method('find')->willThrowException(new RuntimeException('table locked'));

		$response = $this->controller->restorePreview(id: 'x');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to preview the restore: table locked'], $response->getData());
	}//end testRestorePreviewOfAFailingLookupAnswers500()

	/**
	 * A destroy right that refuses answers with its refusal, before any preview is computed.
	 *
	 * @return void
	 */
	public function testDestructionPreviewAnswersTheDestroyRightRefusal(): void {
		$this->signInAdmin();
		$this->objectMapper->method('find')->willReturn($this->deletedObject());
		$this->destroyRight->method('refusalFor')->willReturn(
			new DestructionRefusedException(
				rule: 'legal-hold',
				reason: 'Held.',
				answer: new RefusalAnswer(statusCode: 423)
			)
		);
		$this->scope->expects($this->never())->method('preview');

		$response = DeletedControllerFactory::destructionOf($this->controller)->destructionPreview(id: 'x');

		$this->assertSame(423, $response->getStatus());
		$this->assertSame('legal-hold', $response->getData()['rule']);
		$this->assertSame('Held.', $response->getData()['message']);
	}//end testDestructionPreviewAnswersTheDestroyRightRefusal()

	/**
	 * A destruction preview of an unreadable object answers 404, not a server error.
	 *
	 * @return void
	 */
	public function testDestructionPreviewOfAMissingObjectAnswers404(): void {
		$this->signInAdmin();
		$this->objectMapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$response = DeletedControllerFactory::destructionOf($this->controller)->destructionPreview(id: 'x');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}//end testDestructionPreviewOfAMissingObjectAnswers404()

	/**
	 * A failing destruction preview answers the generic 500, without the error text.
	 *
	 * @return void
	 */
	public function testAFailingDestructionPreviewAnswersAGeneric500(): void {
		$this->signInAdmin();
		$this->objectMapper->method('find')->willThrowException(new RuntimeException('secret detail'));

		$response = DeletedControllerFactory::destructionOf($this->controller)->destructionPreview(id: 'x');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $response->getData());
	}//end testAFailingDestructionPreviewAnswersAGeneric500()

	/**
	 * A failing destruction-record read answers the generic 500, without the error text.
	 *
	 * @return void
	 */
	public function testAFailingDestructionRecordReadAnswersAGeneric500(): void {
		$this->signInAdmin();
		$this->auditTrailMapper->method('findObjectActions')->willThrowException(new RuntimeException('secret detail'));

		$response = DeletedControllerFactory::destructionOf($this->controller)->destructionRecord(id: 'x');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $response->getData());
	}//end testAFailingDestructionRecordReadAnswersAGeneric500()

	/**
	 * A destroyed object without records answers an empty, counted list under its uuid.
	 *
	 * @return void
	 */
	public function testADestructionRecordWithoutRecordsIsAnEmptyList(): void {
		$this->signInAdmin();
		$this->auditTrailMapper->method('findObjectActions')->willReturn([]);

		$response = DeletedControllerFactory::destructionOf($this->controller)->destructionRecord(id: 'abc');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['objectUuid' => 'abc', 'total' => 0, 'results' => []], $response->getData());
	}//end testADestructionRecordWithoutRecordsIsAnEmptyList()
}//end class
