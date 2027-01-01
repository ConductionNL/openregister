<?php

/**
 * FlowViewer: the groups a share may name to reach the caller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\Flow
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Flow;

use OCA\OpenRegister\Db\Flow\FlowShares;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Flow\FlowViewer::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowShares::class)]
final class FlowViewerSharingGroupsTest extends TestCase {

	/**
	 * Empty and repeated groups drop out and everyone is added.
	 *
	 * @return void
	 */
	public function testTheCallersGroupsComeWithEveryone(): void {
		$viewer = new FlowViewer(uid: 'anna', groupIds: ['team', '', 'team'], seesUnowned: false);

		$this->assertSame(expected: ['team', FlowShares::EVERYONE], actual: $viewer->sharingGroups());
	}//end testTheCallersGroupsComeWithEveryone()

	/**
	 * A caller in no group is still reached by a share with everyone.
	 *
	 * @return void
	 */
	public function testACallerWithoutGroupsIsStillReachedByEveryone(): void {
		$viewer = new FlowViewer(uid: 'anna', groupIds: [], seesUnowned: false);

		$this->assertSame(expected: [FlowShares::EVERYONE], actual: $viewer->sharingGroups());
	}//end testACallerWithoutGroupsIsStillReachedByEveryone()
}//end class
