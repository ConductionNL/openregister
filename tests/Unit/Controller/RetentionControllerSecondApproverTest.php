<?php

/**
 * POST /api/retention/destruction-lists/{id}/approve: the second approval must come from another archivist.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\RetentionController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Archival\DestructionService;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\RetentionService;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCA\OpenRegister\Tests\Unit\Controller\Support\RetentionControllerFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The archivist who gave the first of two approvals cannot give the second: 403, nothing stored, queued or audited.
 */
final class RetentionControllerSecondApproverTest extends TestCase {

	/**
	 * The object store; the list must not be updated after a refusal.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper $objectMapper;

	/**
	 * The job list; no destruction may be queued after a refusal.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList $jobList;

	/**
	 * The audit trail; no approval may be recorded after a refusal.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper $auditMapper;

	/**
	 * The controller for an archivist approving a list that awaits its second approval from `first`.
	 *
	 * @param string $caller The approving archivist.
	 *
	 * @return RetentionController The controller.
	 */
	private function controller(string $caller): RetentionController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($caller);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$list = new ObjectEntity();
		$list->setObject(
			[
				'status'      => 'awaiting_second_approval',
				'objectCount' => 1,
				'objects'     => [['uuid' => 'destroy-me', 'schema' => null]],
				'approvals'   => [['userId' => 'first', 'timestamp' => '2026-12-01T09:00:00+00:00']],
			]
		);

		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->objectMapper->method('find')->willReturn($list);
		$this->jobList     = $this->createMock(IJobList::class);
		$this->auditMapper = $this->createMock(AuditTrailMapper::class);

		$destruction = $this->createMock(DestructionService::class);
		$destruction->method('withholdDecidedEntries')->willReturnArgument(0);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn([]);

		return RetentionControllerFactory::create(
			$request,
			$this->createMock(RetentionService::class),
			$this->createMock(ObjectRetentionHandler::class),
			$this->createMock(SaveObject::class),
			$this->objectMapper,
			$this->createMock(SchemaMapper::class),
			$this->auditMapper,
			$destruction,
			$this->jobList,
			$session,
			new NullLogger()
		);
	}//end controller()

	/**
	 * The first approver approving again is a 403 that stores, queues and audits nothing.
	 *
	 * @return void
	 */
	public function testTheFirstApproverCannotGiveTheSecondApproval(): void {
		$controller = $this->controller(caller: 'first');
		$this->objectMapper->expects($this->never())->method('update');
		$this->jobList->expects($this->never())->method('add');
		$this->auditMapper->expects($this->never())->method('recordObjectEvent');

		$response = $controller->approveDestructionList('list-uuid');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'Second approval must be from a different archivist'], $response->getData());
	}//end testTheFirstApproverCannotGiveTheSecondApproval()

	/**
	 * Another archivist's second approval goes through: the list is stored approved and its destruction queued.
	 *
	 * @return void
	 */
	public function testAnotherArchivistGivesTheSecondApproval(): void {
		$controller = $this->controller(caller: 'second');
		$this->objectMapper->expects($this->once())->method('update');
		$this->jobList->expects($this->once())->method('add');

		$response = $controller->approveDestructionList('list-uuid');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('approved', $response->getData()['status']);
	}//end testAnotherArchivistGivesTheSecondApproval()
}//end class
