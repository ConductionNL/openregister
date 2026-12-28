<?php

/**
 * FlowNodeIconResolver serves a node's icon, or the app's own when the node's does not resolve.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeIconResolver;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/flow-nodes/spec.md
 */
class FlowNodeIconResolverTest extends TestCase {

	public function testANodeWithAnIconKeepsIt(): void {
		$node = $this->createMock(IFlowNode::class);
		$node->method('getIcon')->willReturn('/img/own.svg');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$this->assertSame('/img/own.svg', (new FlowNodeIconResolver($logger, null))->iconFor($node, 'a.b'));
	}

	public function testAMissingIconIsLoggedAndTheAppIconServed(): void {
		$node = $this->createMock(IFlowNode::class);
		$node->method('getIcon')->willThrowException(new \RuntimeException('no such image'));
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->with('openregister', 'app-dark.svg')->willReturn('/apps/openregister/img/app-dark.svg');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('The node "a.b" names an icon'));

		$this->assertSame('/apps/openregister/img/app-dark.svg', (new FlowNodeIconResolver($logger, $urls))->iconFor($node, 'a.b'));
	}

	public function testNoIconAtAllWhenTheFallbackFailsToo(): void {
		$node = $this->createMock(IFlowNode::class);
		$node->method('getIcon')->willThrowException(new \RuntimeException('gone'));
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willThrowException(new \RuntimeException('also gone'));

		$this->assertNull((new FlowNodeIconResolver($this->createMock(LoggerInterface::class), $urls))->iconFor($node, 'a.b'));
		$this->assertNull((new FlowNodeIconResolver($this->createMock(LoggerInterface::class), null))->iconFor($node, 'a.b'));
	}
}
