<?php

/**
 * FlowViewerTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Who may see, edit and run a flow: the owner always; a share grants reading, and running only when it says so; an
 * unowned flow is seen and edited only by a viewer allowed to see unowned flows, and never run.
 */
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowShares::class)]
#[CoversClass(\OCA\OpenRegister\Db\Flow\FlowViewer::class)]
class FlowViewerTest extends TestCase {

	/**
	 * A flow with this owner and these share entries.
	 *
	 * @param string|null                     $owner  The owner.
	 * @param array<int, array<string, mixed>> $shares The share entries.
	 *
	 * @return Flow
	 */
	private static function flow(?string $owner, array $shares=[]): Flow {
		$flow = new Flow();
		$flow->setOwner($owner);
		$flow->applyShares($shares);

		return $flow;
	}//end flow()

	public function testTheOwnerSeesEditsAndRuns(): void {
		$viewer = new FlowViewer(uid: 'alice', groupIds: [], seesUnowned: false);
		$flow   = self::flow('alice');

		$this->assertTrue($viewer->sees($flow));
		$this->assertTrue($viewer->mayEdit($flow));
		$this->assertTrue($viewer->mayRun($flow));
	}//end testTheOwnerSeesEditsAndRuns()

	public function testAnOwnerWithSurroundingSpacesIsStillTheOwner(): void {
		$this->assertTrue((new FlowViewer(uid: 'alice', groupIds: [], seesUnowned: false))->mayEdit(self::flow(' alice ')));
	}//end testAnOwnerWithSurroundingSpacesIsStillTheOwner()

	public function testAStrangerSeesEditsAndRunsNothing(): void {
		$viewer = new FlowViewer(uid: 'bob', groupIds: ['finance'], seesUnowned: true);
		$flow   = self::flow('alice');

		$this->assertFalse($viewer->sees($flow));
		$this->assertFalse($viewer->mayEdit($flow));
		$this->assertFalse($viewer->mayRun($flow));
	}//end testAStrangerSeesEditsAndRunsNothing()

	public function testAReadShareGrantsSeeingButNotEditingOrRunning(): void {
		$viewer = new FlowViewer(uid: 'bob', groupIds: [], seesUnowned: false);
		$flow   = self::flow('alice', [['type' => 'user', 'id' => 'bob', 'permission' => 'read']]);

		$this->assertTrue($viewer->sees($flow));
		$this->assertFalse($viewer->mayEdit($flow));
		$this->assertFalse($viewer->mayRun($flow));
	}//end testAReadShareGrantsSeeingButNotEditingOrRunning()

	public function testARunShareToAGroupGrantsSeeingAndRunningButNotEditing(): void {
		$viewer = new FlowViewer(uid: 'bob', groupIds: ['finance'], seesUnowned: false);
		$flow   = self::flow('alice', [['type' => 'group', 'id' => 'finance', 'permission' => 'run']]);

		$this->assertTrue($viewer->sees($flow));
		$this->assertTrue($viewer->mayRun($flow));
		$this->assertFalse($viewer->mayEdit($flow));
	}//end testARunShareToAGroupGrantsSeeingAndRunningButNotEditing()

	public function testAShareToEveryoneReachesAnySignedInViewer(): void {
		$viewer = new FlowViewer(uid: 'bob', groupIds: [], seesUnowned: false);
		$flow   = self::flow('alice', [['type' => 'group', 'id' => 'authenticated', 'permission' => 'read']]);

		$this->assertTrue($viewer->sees($flow));
		$this->assertFalse($viewer->mayRun($flow));
	}//end testAShareToEveryoneReachesAnySignedInViewer()

	public function testAnUnownedFlowIsSeenAndEditedOnlyWhenAllowedAndNeverRun(): void {
		$allowed   = new FlowViewer(uid: 'admin', groupIds: [], seesUnowned: true);
		$notAllowed = new FlowViewer(uid: 'bob', groupIds: [], seesUnowned: false);
		$flow      = self::flow('  ', [['type' => 'user', 'id' => 'bob', 'permission' => 'run']]);

		$this->assertTrue($allowed->sees($flow));
		$this->assertTrue($allowed->mayEdit($flow));
		$this->assertFalse($allowed->mayRun($flow));
		$this->assertFalse($notAllowed->sees($flow));
		$this->assertFalse($notAllowed->mayEdit($flow));
		$this->assertFalse($notAllowed->mayRun($flow));
		$this->assertFalse($allowed->mayRun(self::flow(null)));
	}//end testAnUnownedFlowIsSeenAndEditedOnlyWhenAllowedAndNeverRun()

	public function testAViewerWithoutAUidEditsAndRunsNothingOwned(): void {
		$viewer = new FlowViewer(uid: '', groupIds: ['authenticated'], seesUnowned: false);
		$flow   = self::flow('alice', [['type' => 'group', 'id' => 'authenticated', 'permission' => 'run']]);

		$this->assertFalse($viewer->sees($flow));
		$this->assertFalse($viewer->mayEdit($flow));
		$this->assertFalse($viewer->mayRun($flow));
	}//end testAViewerWithoutAUidEditsAndRunsNothingOwned()
}//end class
