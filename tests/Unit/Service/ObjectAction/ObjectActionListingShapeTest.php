<?php

/**
 * The listing entries an action definition and a lifecycle move shape themselves into
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use PHPUnit\Framework\TestCase;

/**
 * An entry carries the same keys in the same order for a definition and for a move.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ObjectActionListingShapeTest extends TestCase {

	/**
	 * A move becomes a transition entry, available unless blocked, staying on the page.
	 *
	 * @return void
	 */
	public function testMoveListingShapesATransitionEntry(): void {
		$entry = ObjectActionDefinition::moveListing(
			move: ['action' => 'approve', 'label' => 'Approve', 'blocked' => true],
			inputs: ['a' => 1]
		);

		$this->assertSame(
			['key', 'kind', 'label', 'description', 'icon', 'surfaces', 'available', 'inputs', 'confirm', 'mode', 'next'],
			array_keys($entry)
		);
		$this->assertSame('approve', $entry['key']);
		$this->assertSame(ObjectActionDefinition::KIND_TRANSITION, $entry['kind']);
		$this->assertFalse($entry['available']);
		$this->assertSame(['a' => 1], $entry['inputs']);
		$this->assertSame('stay', $entry['next']);
		$this->assertSame('sync', $entry['mode']);
	}//end testMoveListingShapesATransitionEntry()

	/**
	 * A move without a label is named after its action, and is available when not blocked.
	 *
	 * @return void
	 */
	public function testMoveListingFallsBackToTheActionName(): void {
		$entry = ObjectActionDefinition::moveListing(move: ['action' => 'close'], inputs: []);

		$this->assertSame('close', $entry['label']);
		$this->assertTrue($entry['available']);
		$this->assertSame(ObjectActionDefinition::DEFAULT_SURFACES, $entry['surfaces']);
	}//end testMoveListingFallsBackToTheActionName()
}//end class
