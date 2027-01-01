<?php

/**
 * Unit test for FlowRunEnding.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Service\Flow\FlowRunEnding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamRelease::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunEnding::class)]
class FlowRunEndingTest extends TestCase {

	public function testAnEnabledFlowThatEndedOnItsOwnStaysEnabled(): void {
		$release = (new FlowRunEnding(owner: 'alice', enabled: true, forcedTerminal: null, endedAt: new DateTime()))->release();

		$this->assertTrue(condition: $release->enabled);
		$this->assertSame(expected: 'alice', actual: $release->owner);
		$this->assertSame(expected: [], actual: $release->claimedPlaces);
	}

	public function testAForcedTerminalDisablesTheFlow(): void {
		$release = (new FlowRunEnding(owner: 'alice', enabled: true, forcedTerminal: 'stopped', endedAt: new DateTime()))->release();

		$this->assertFalse(condition: $release->enabled);
	}

	public function testADisabledFlowStaysDisabled(): void {
		$release = (new FlowRunEnding(owner: 'bob', enabled: false, forcedTerminal: null, endedAt: new DateTime()))->release();

		$this->assertFalse(condition: $release->enabled);
		$this->assertSame(expected: 'bob', actual: $release->owner);
	}
}//end class
