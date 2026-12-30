<?php

/**
 * Unit tests for approving a transfer list through {@see \OCA\OpenRegister\Controller\TransferController}.
 *
 * Approving a list is open to an archivist or an administrator, queues the
 * list's TransferExecutionJob and writes an `archival.transfer_approved`
 * audit entry, so an approved list does not wait for a second action.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ComplianceJobHandlesInterface;
use OCA\OpenRegister\Controller\TransferController;
use OCA\OpenRegister\Service\Edepot\TransferListService;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\TransferControllerFactory;
use OCP\AppFramework\Http;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * TransferControllerApprovalTest.
 */
class TransferControllerApprovalTest extends TestCase {

	private TransferRecordService&MockObject $records;

	private IJobList&MockObject $jobList;

	private TransferListService&MockObject $listService;

	protected function setUp(): void {
		$this->records = $this->createMock(originalClassName: TransferRecordService::class);
		$this->jobList = $this->createMock(originalClassName: IJobList::class);
		$this->listService = $this->createMock(originalClassName: TransferListService::class);
	}//end setUp()

	/**
	 * Build the controller for a caller with the given groups.
	 *
	 * @param string|null        $uid    The signed-in user, or null for nobody.
	 * @param IGroupManager|null $groups The group manager.
	 *
	 * @return TransferController
	 */
	private function controllerFor(?string $uid, ?IGroupManager $groups): TransferController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return TransferControllerFactory::create(
			'openregister',
			$this->createMock(originalClassName: IRequest::class),
			$this->records,
			$this->jobList,
			$this->createMock(originalClassName: LoggerInterface::class),
			$this->listService,
			$session,
			null,
			null,
			$groups,
		);
	}//end controllerFor()

	/**
	 * A group manager answering the archivist and administrator questions.
	 *
	 * @param bool $archivist Whether the caller is in the archivaris group.
	 * @param bool $admin     Whether the caller is an administrator.
	 *
	 * @return IGroupManager
	 */
	private function groupsWith(bool $archivist, bool $admin): IGroupManager {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			fn (string $uid, string $group): bool => ($archivist === true && $group === TransferController::ARCHIVIST_GROUP)
		);
		$groups->method('isAdmin')->willReturn($admin);

		return $groups;
	}//end groupsWith()

	/**
	 * A list of 8 objects in review, and its approved form.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
	 */
	private static function listInReviewAndApproved(): array {
		$inReview = ['uuid' => 'tl-8', 'status' => 'in_review', 'objectCount' => 8];
		$approved = $inReview;
		$approved['status'] = 'approved';
		$approved['approvalMetadata'] = ['approvedBy' => 'archivist-1', 'approvedAt' => '2026-12-28T15:00:00+00:00'];

		return [$inReview, $approved];
	}//end listInReviewAndApproved()

	/**
	 * Scenario "Archivist approves a transfer list": the list is approved, its
	 * execution job is queued and the approval is audited by name.
	 *
	 * @return void
	 */
	public function testArchivistApprovalQueuesTheTransferAndAuditsIt(): void {
		[$inReview, $approved] = self::listInReviewAndApproved();
		$this->records->method('loadTransferList')->with('tl-8')->willReturn($inReview);
		$this->listService->expects($this->once())->method('approveTransferList')
			->with($inReview, 'archivist-1')->willReturn($approved);

		$this->jobList->expects($this->once())->method('add')
			->with(ComplianceJobHandlesInterface::TRANSFER_EXECUTION, ['transferListId' => 'tl-8', 'attempt' => 1]);
		$this->records->expects($this->once())->method('recordApproval')
			->with('tl-8', ['approvedBy' => 'archivist-1', 'objectCount' => 8])
			->willReturn(true);

		$response = $this->controllerFor(uid: 'archivist-1', groups: $this->groupsWith(archivist: true, admin: false))->approve(id: 'tl-8');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'approved', actual: $response->getData()['status']);
	}//end testArchivistApprovalQueuesTheTransferAndAuditsIt()

	/**
	 * An administrator who is not an archivist may approve as well.
	 *
	 * @return void
	 */
	public function testAdministratorMayApprove(): void {
		[$inReview, $approved] = self::listInReviewAndApproved();
		$this->records->method('loadTransferList')->willReturn($inReview);
		$this->listService->expects($this->once())->method('approveTransferList')->willReturn($approved);
		$this->jobList->expects($this->once())->method('add');

		$response = $this->controllerFor(uid: 'admin', groups: $this->groupsWith(archivist: false, admin: true))->approve(id: 'tl-8');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
	}//end testAdministratorMayApprove()

	/**
	 * Any other user is refused with 403, and nothing is approved, queued or audited.
	 *
	 * @return void
	 */
	public function testOtherUserIsRefused(): void {
		$this->listService->expects($this->never())->method('approveTransferList');
		$this->jobList->expects($this->never())->method('add');
		$this->records->expects($this->never())->method('recordApproval');

		$response = $this->controllerFor(uid: 'clerk', groups: $this->groupsWith(archivist: false, admin: false))->approve(id: 'tl-8');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testOtherUserIsRefused()

	/**
	 * Without a group manager nobody can be shown to be an archivist: refused.
	 *
	 * @return void
	 */
	public function testMissingGroupManagerFailsClosed(): void {
		$this->listService->expects($this->never())->method('approveTransferList');

		$response = $this->controllerFor(uid: 'archivist-1', groups: null)->approve(id: 'tl-8');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testMissingGroupManagerFailsClosed()

	/**
	 * A caller who is not signed in gets 401.
	 *
	 * @return void
	 */
	public function testAnonymousCallerGets401(): void {
		$this->listService->expects($this->never())->method('approveTransferList');

		$response = $this->controllerFor(uid: null, groups: $this->groupsWith(archivist: true, admin: true))->approve(id: 'tl-8');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testAnonymousCallerGets401()

	/**
	 * A refused approval (the list is not in review) queues nothing and audits nothing.
	 *
	 * @return void
	 */
	public function testRefusedApprovalStartsNothing(): void {
		$this->records->method('loadTransferList')->willReturn(['uuid' => 'tl-8', 'status' => 'approved']);
		$this->listService->method('approveTransferList')->willThrowException(new InvalidArgumentException('not in review'));
		$this->jobList->expects($this->never())->method('add');
		$this->records->expects($this->never())->method('recordApproval');

		$response = $this->controllerFor(uid: 'archivist-1', groups: $this->groupsWith(archivist: true, admin: false))->approve(id: 'tl-8');

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
	}//end testRefusedApprovalStartsNothing()

	/**
	 * An unknown list answers 404 and queues and audits nothing.
	 *
	 * @return void
	 */
	public function testUnknownListStartsNothing(): void {
		$this->records->method('loadTransferList')->willReturn(null);
		$this->jobList->expects($this->never())->method('add');
		$this->records->expects($this->never())->method('recordApproval');

		$response = $this->controllerFor(uid: 'archivist-1', groups: $this->groupsWith(archivist: true, admin: false))->approve(id: 'missing');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
	}//end testUnknownListStartsNothing()
}//end class
