<?php

/**
 * Direct tests for FlowService::assertEditable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowDefinitionStore;
use OCA\OpenRegister\Service\Flow\FlowDeletionSweep;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancer;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCA\OpenRegister\Service\Flow\FlowRunDispatch;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowServicePlatform;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Only the owner or an administrator may change a flow; a share grants read or run, never edit.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowAdoption::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSaveTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowViewer::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FlowEditRefused::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeletionSweep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowServicePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowShares::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowServiceAssertEditableDirectTest extends TestCase {

	/**
	 * A flow owned by this user, shared to read with bram and to run with carla.
	 *
	 * @param string $owner The owner, empty for an unowned flow.
	 *
	 * @return Flow
	 */
	private function flow(string $owner): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOwner($owner);
		$flow->setOrganisation('org-a');
		$flow->applyShares([
			['type' => 'user', 'id' => 'bram', 'permission' => 'read'],
			['type' => 'user', 'id' => 'carla', 'permission' => 'run'],
		]);

		return $flow;
	}//end flow()

	/**
	 * The service for one caller.
	 *
	 * @param string|null $uid         The caller, or null when nobody is signed in.
	 * @param bool        $isAdmin     Whether they administer the instance.
	 * @param bool        $seesUnowned Whether they hold the right over unowned flows.
	 *
	 * @return FlowService
	 */
	private function service(?string $uid, bool $isAdmin = false, bool $seesUnowned = false): FlowService {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$access = $this->createMock(FlowAccess::class);
		$access->method('currentUser')->willReturn($user);
		$access->method('callerIsAdmin')->willReturn($isAdmin);
		$access->method('may')->willReturn($seesUnowned);
		$access->method('groupIdsOf')->willReturn([]);

		return new FlowService(
			new FlowDefinitionStore($this->createMock(FlowMapper::class), $this->createMock(FlowTriggerIndex::class)),
			new FlowRunDispatch($this->createMock(FlowRunService::class), $this->createMock(FlowRunAdvancer::class), new FlowRunAuthorization(access: $access)),
			new FlowDeletionSweep($this->createMock(FlowRunMapper::class), $this->createMock(FlowRunStepMapper::class), $this->createMock(FlowStateMapper::class)),
			new FlowServicePlatform($session, $this->createMock(LoggerInterface::class), $this->createMock(ContainerInterface::class))
		);
	}//end service()

	/**
	 * Whether this caller is refused an edit of this flow.
	 *
	 * @param FlowService $service The caller's service.
	 * @param Flow        $flow    The flow.
	 *
	 * @return bool
	 */
	private function refused(FlowService $service, Flow $flow): bool {
		try {
			$service->assertEditable($flow);
		} catch (FlowEditRefused $e) {
			return true;
		}

		return false;
	}//end refused()

	/**
	 * The owner and an administrator may change the flow.
	 *
	 * @return void
	 */
	public function testOwnerAndAdministratorMayEdit(): void {
		$this->assertFalse($this->refused($this->service(uid: 'anja'), $this->flow(owner: 'anja')));
		$this->assertFalse($this->refused($this->service(uid: 'beheerder', isAdmin: true), $this->flow(owner: 'anja')));
	}//end testOwnerAndAdministratorMayEdit()

	/**
	 * 🔴 A read or run recipient and a stranger are refused, even with the right over unowned flows.
	 *
	 * @return void
	 */
	public function testRecipientsAndStrangersAreRefused(): void {
		foreach (['bram', 'carla', 'dirk'] as $uid) {
			$this->assertTrue($this->refused($this->service(uid: $uid, seesUnowned: true), $this->flow(owner: 'anja')), $uid);
		}
	}//end testRecipientsAndStrangersAreRefused()

	/**
	 * The owner is compared exactly: surrounding blanks on the stored owner are ignored, another case is someone else.
	 *
	 * @return void
	 */
	public function testTheOwnerIsComparedExactly(): void {
		$this->assertFalse($this->refused($this->service(uid: 'anja'), $this->flow(owner: ' anja ')));
		$this->assertTrue($this->refused($this->service(uid: 'Anja'), $this->flow(owner: 'anja')));
	}//end testTheOwnerIsComparedExactly()

	/**
	 * An unowned flow is editable only with the right over unowned flows.
	 *
	 * @return void
	 */
	public function testAnUnownedFlowNeedsTheRight(): void {
		$this->assertFalse($this->refused($this->service(uid: 'dirk', seesUnowned: true), $this->flow(owner: '')));
		$this->assertTrue($this->refused($this->service(uid: 'dirk'), $this->flow(owner: '')));
	}//end testAnUnownedFlowNeedsTheRight()

	/**
	 * 🔴 Nobody signed in may change neither an owned nor an unowned flow.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsRefused(): void {
		$this->assertTrue($this->refused($this->service(uid: null), $this->flow(owner: 'anja')));
		$this->assertTrue($this->refused($this->service(uid: null, seesUnowned: true), $this->flow(owner: '')));
	}//end testNobodySignedInIsRefused()
}//end class
