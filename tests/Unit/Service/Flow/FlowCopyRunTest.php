<?php

/**
 * Unit tests for FlowCopyRun.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowCopyRun;
use PHPUnit\Framework\TestCase;

/**
 * A run knows the flows it started with and the ones it copies, and whether it writes.
 */
class FlowCopyRunTest extends TestCase {
	public function testARunKnowsTheFlowsThatHaveTheirObject(): void {
		$run = new FlowCopyRun(apply: false, copied: ['f1']);

		$this->assertFalse(condition: $run->apply);
		$this->assertTrue(condition: $run->has(uuid: 'f1'));
		$this->assertFalse(condition: $run->has(uuid: 'f2'));
	}

	public function testACopiedFlowIsAdded(): void {
		$run = new FlowCopyRun(apply: true);
		$run->add(uuid: 'f2');

		$this->assertTrue(condition: $run->apply);
		$this->assertTrue(condition: $run->has(uuid: 'f2'));
	}
}
