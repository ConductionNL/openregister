<?php

/**
 * FlowNodeConfigSurface adds what a node declares: config keys, config form and required right.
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

use OCA\OpenRegister\Service\Flow\FlowNodeConfigSurface;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeRequiresRight;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-nodes/spec.md
 */
class FlowNodeConfigSurfaceTest extends TestCase {

	public function testAPlainNodeLeavesTheEntryAlone(): void {
		$surface = new FlowNodeConfigSurface();
		$node    = $this->createMock(IFlowNode::class);

		$this->assertSame(['id' => 'x'], $surface->withConfigSurface($node, ['id' => 'x']));
		$this->assertNull($surface->requiredRightOf($node));
	}

	public function testANodeDeclaringKeysAndAFormAddsBoth(): void {
		$node = $this->createMock(FlowNodeWithSurface::class);
		$node->method('configKeys')->willReturn(['a' => 'url', 'b' => 'method']);
		$node->method('configForm')->willReturn(['f' => ['name' => 'url']]);

		$entry = (new FlowNodeConfigSurface())->withConfigSurface($node, ['id' => 'x']);

		$this->assertSame(['url', 'method'], $entry['configKeys']);
		$this->assertSame([['name' => 'url']], $entry['configForm']);
	}

	public function testANodeThatReadsNoConfigGivesAnEmptyKeyListNotAnAbsentOne(): void {
		$node = $this->createMock(FlowNodeWithKeys::class);
		$node->method('configKeys')->willReturn([]);

		$entry = (new FlowNodeConfigSurface())->withConfigSurface($node, []);

		$this->assertSame([], $entry['configKeys']);
		$this->assertArrayNotHasKey('configForm', $entry);
	}

	public function testTheRightARequiringNodeDeclaresIsReturned(): void {
		$node = $this->createMock(FlowNodeWithRight::class);
		$node->method('requiredRight')->with([])->willReturn('flow.http');

		$this->assertSame('flow.http', (new FlowNodeConfigSurface())->requiredRightOf($node));
	}
}

interface FlowNodeWithSurface extends IFlowNode, IFlowNodeConfigKeys, IFlowNodeConfigForm {
}

interface FlowNodeWithKeys extends IFlowNode, IFlowNodeConfigKeys {
}

interface FlowNodeWithRight extends IFlowNode, IFlowNodeRequiresRight {
}
