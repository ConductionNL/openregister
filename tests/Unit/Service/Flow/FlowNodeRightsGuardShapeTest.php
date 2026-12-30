<?php

/**
 * FlowNodeRightsGuard: how a document's steps and the administrator's map are read.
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

use OCA\OpenRegister\Service\Flow\FlowDocumentEdit;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRightRefused;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeRequiresRight;
use OCP\IAppConfig;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The step labels a refusal names, the entries skipped, and the stored map's filtering.
 */
#[CoversClass(FlowNodeRightsGuard::class)]
#[UsesClass(FlowNodeRightRefused::class)]
#[UsesClass(FlowDocumentEdit::class)]
final class FlowNodeRightsGuardShapeTest extends TestCase {

	/**
	 * A guard whose every registered node needs `flow.node.x`, whose access answers $may, with the stored map.
	 *
	 * @param bool   $may   Whether the user holds the right.
	 * @param string $map   The stored map, as JSON.
	 * @param int    $asked How often access is expected to be asked, or -1 for any.
	 *
	 * @return FlowNodeRightsGuard
	 */
	private function guard(bool $may, string $map='{}', int $asked=-1): FlowNodeRightsGuard {
		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeRequiresRight::class]);
		$node->method('requiredRight')->willReturn('flow.node.x');
		$node->method('declaredRights')->willReturn(['flow.node.x' => 'Use x.']);
		$nodes = $this->createMock(FlowNodeRegistryInterface::class);
		$nodes->method('get')->willReturn($node);
		$nodes->method('palette')->willReturn([['id' => 'a'], ['id' => 'b']]);
		$access = $this->createMock(FlowAccessInterface::class);
		$expect = $this->any();
		if ($asked >= 0) {
			$expect = $this->exactly($asked);
		}

		$access->expects($expect)->method('may')->willReturn($may);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($map);

		return new FlowNodeRightsGuard(nodes: $nodes, access: $access, appConfig: $config);
	}//end guard()

	/**
	 * The step a refusal names, for one node entry.
	 *
	 * @param array<int|string, mixed> $nodes The document's nodes.
	 *
	 * @return string|null The refused step's label, or null when nothing was refused.
	 */
	private function refusedStep(array $nodes): ?string {
		try {
			$this->guard(may: false)->assertMayAuthor($this->createMock(IUser::class), new FlowDocumentEdit(document: ['nodes' => $nodes]));
		} catch (FlowNodeRightRefused $refused) {
			return $refused->step;
		}

		return null;
	}//end refusedStep()

	/**
	 * A refusal names the step by its label, else its name, else its id, else its position.
	 *
	 * @return void
	 */
	public function testTheRefusedStepIsNamedByLabelNameIdOrPosition(): void {
		$this->assertSame('L', $this->refusedStep([['type' => 't', 'label' => 'L', 'name' => 'N', 'id' => 'I']]));
		$this->assertSame('N', $this->refusedStep([['type' => 't', 'name' => 'N', 'id' => 'I']]));
		$this->assertSame('I', $this->refusedStep([['type' => 't', 'id' => 'I']]));
		$this->assertSame('3', $this->refusedStep([3 => ['type' => 't']]));
	}//end testTheRefusedStepIsNamedByLabelNameIdOrPosition()

	/**
	 * Entries without a type, entries that are not objects and node lists that are not lists are skipped.
	 *
	 * @return void
	 */
	public function testUntypedAndMalformedEntriesAreSkipped(): void {
		$this->assertNull($this->refusedStep(['broken', ['type' => '  '], ['id' => 'x']]));
		$this->assertSame('second', $this->refusedStep(['broken', ['type' => ' t ', 'id' => 'second']]));

		$this->guard(may: false, asked: 0)->assertMayAuthor($this->createMock(IUser::class), new FlowDocumentEdit(document: ['nodes' => 'nope', 'edges' => 7]));
	}//end testUntypedAndMalformedEntriesAreSkipped()

	/**
	 * One right is asked for once, however many steps need it, across the new and the stored document.
	 *
	 * @return void
	 */
	public function testOneRightIsAskedForOnce(): void {
		$this->guard(may: true, asked: 1)->assertMayAuthor(
			$this->createMock(IUser::class),
			new FlowDocumentEdit(document: ['nodes' => [['type' => 'a'], ['type' => 'b']]], stored: ['edges' => [['type' => 'c']]])
		);
	}//end testOneRightIsAskedForOnce()

	/**
	 * The stored map keeps only a non-empty type with a non-empty right or null.
	 *
	 * @return void
	 */
	public function testTheStoredMapKeepsOnlyWellFormedEntries(): void {
		$map = $this->guard(may: true, map: '{"a":"r.a","b":null,"":"r.empty","c":"","d":5,"e":["r"]}')->adminMap();

		$this->assertSame(['a' => 'r.a', 'b' => null], $map);
	}//end testTheStoredMapKeepsOnlyWellFormedEntries()

	/**
	 * A mapped type's own declaration is left out; the map's rights are named after the administrator.
	 *
	 * @return void
	 */
	public function testTheNodeRightsSkipAMappedTypesOwnDeclaration(): void {
		$rights = $this->guard(may: true, map: '{"a":"r.admin","z":null}')->nodeRights();

		$this->assertSame(['flow.node.x', 'r.admin'], array_keys($rights));
		$this->assertSame(['b'], $rights['flow.node.x']['nodeTypes']);
		$this->assertSame(['a'], $rights['r.admin']['nodeTypes']);
		$this->assertSame('Use the step "a" in a flow (set by an administrator).', $rights['r.admin']['description']);
	}//end testTheNodeRightsSkipAMappedTypesOwnDeclaration()
}//end class
