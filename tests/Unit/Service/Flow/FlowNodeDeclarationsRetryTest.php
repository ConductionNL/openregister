<?php

/**
 * FlowNodeDeclarations: a retry the engine refuses is refused when the flow is saved.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\FlowNodeDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepRetry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowErrorPolicy::class)]
class FlowNodeDeclarationsRetryTest extends TestCase {

	/**
	 * A retry that is no object names the node and the fault.
	 *
	 * @return void
	 */
	public function testARetryThatIsNoObjectIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Flow node "send" declares a retry the engine refuses: retry must be an object with attempts, delaySeconds and backoff.');

		(new FlowNodeDeclarations())->extract(['nodes' => [['id' => 'send', 'type' => 'mail.send', 'retry' => 'often']]]);
	}//end testARetryThatIsNoObjectIsRefused()

	/**
	 * A retry within the caps passes.
	 *
	 * @return void
	 */
	public function testARetryWithinTheCapsPasses(): void {
		$nodes = (new FlowNodeDeclarations())->extract(['nodes' => [['id' => 'send', 'type' => 'mail.send', 'retry' => ['attempts' => 2, 'delaySeconds' => 5]]]]);

		$this->assertSame(['send'], array_keys($nodes));
	}//end testARetryWithinTheCapsPasses()
}//end class
