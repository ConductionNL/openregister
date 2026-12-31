<?php

/**
 * The palette icon fallback of a flow node.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeIcon;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeIcon::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowNodeIconTest extends TestCase {

	/**
	 * A node whose icon is the given value, or that throws when asked.
	 *
	 * @param string|null $icon The icon, or null to throw.
	 *
	 * @return IFlowNode
	 */
	private function node(?string $icon): IFlowNode {
		$node = $this->createMock(IFlowNode::class);
		if ($icon === null) {
			$node->method('getIcon')->willThrowException(new \RuntimeException('no such image'));
			return $node;
		}

		$node->method('getIcon')->willReturn($icon);

		return $node;
	}//end node()

	/**
	 * The node's own icon is served and nothing is logged.
	 *
	 * @return void
	 */
	public function testTheNodesOwnIconIsServed(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$icons = new FlowNodeIcon(logger: $logger);

		$this->assertSame('/own.svg', $icons->iconFor(node: $this->node('/own.svg'), type: 'a.node'));
	}//end testTheNodesOwnIconIsServed()

	/**
	 * A missing icon is logged with the node type and replaced by the app icon.
	 *
	 * @return void
	 */
	public function testAMissingIconIsLoggedAndReplacedByTheAppIcon(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->callback(
			static fn (string $message): bool => str_contains($message, '"a.node"') && str_contains($message, 'no such image')
		));
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->with('openregister', 'app-dark.svg')->willReturn('/app-dark.svg');

		$icons = new FlowNodeIcon(logger: $logger, urls: $urls);

		$this->assertSame('/app-dark.svg', $icons->iconFor(node: $this->node(null), type: 'a.node'));
	}//end testAMissingIconIsLoggedAndReplacedByTheAppIcon()

	/**
	 * Without a URL generator, or when it throws, the fallback is no icon.
	 *
	 * @return void
	 */
	public function testNoFallbackMeansNoIcon(): void {
		$logger = $this->createStub(LoggerInterface::class);
		$this->assertNull((new FlowNodeIcon(logger: $logger))->iconFor(node: $this->node(null), type: 'x'));

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willThrowException(new \RuntimeException('gone'));
		$this->assertNull((new FlowNodeIcon(logger: $logger, urls: $urls))->iconFor(node: $this->node(null), type: 'x'));
	}//end testNoFallbackMeansNoIcon()
}//end class
