<?php

/**
 * One entry of the node palette.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeIcon;
use OCA\OpenRegister\Service\Flow\FlowNodeTaxonomyResolver;
use OCA\OpenRegister\Service\Flow\FlowPaletteEntry;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeRequiresRight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowPaletteEntry::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowPaletteEntryTest extends TestCase {

	/**
	 * The palette entry builder over fixed taxonomy answers and a fixed icon.
	 *
	 * @return FlowPaletteEntry
	 */
	private function entries(): FlowPaletteEntry {
		$taxonomy = $this->createMock(FlowNodeTaxonomyResolver::class);
		$taxonomy->method('roleOf')->willReturn('action');
		$taxonomy->method('kindOf')->willReturn('data');
		$taxonomy->method('categoryOf')->willReturn('objects');
		$icons = $this->createMock(FlowNodeIcon::class);
		$icons->method('iconFor')->willReturn('/icon.svg');

		return new FlowPaletteEntry(taxonomy: $taxonomy, icons: $icons);
	}//end entries()

	/**
	 * A plain node yields its display data, taxonomy and icon, with no config surface and no right.
	 *
	 * @return void
	 */
	public function testAPlainNodeYieldsItsDisplayDataAndTaxonomy(): void {
		$node = $this->createMock(IFlowNode::class);
		$node->method('getDisplayName')->willReturn('Read');
		$node->method('getDescription')->willReturn('Reads objects');

		$entry = $this->entries()->of(node: $node, id: 'openregister.object-read');

		$this->assertSame(
			[
				'id' => 'openregister.object-read',
				'displayName' => 'Read',
				'description' => 'Reads objects',
				'icon' => '/icon.svg',
				'role' => 'action',
				'kind' => 'data',
				'category' => 'objects',
				'aliases' => [],
				'requiresRight' => null,
			],
			$entry
		);
	}//end testAPlainNodeYieldsItsDisplayDataAndTaxonomy()

	/**
	 * A node with config keys, a config form and a required right adds each of them as a list or value.
	 *
	 * @return void
	 */
	public function testTheConfigSurfaceAndTheRequiredRightAreAdded(): void {
		$node = $this->createMockForIntersectionOfInterfaces(
			[IFlowNode::class, IFlowNodeConfigKeys::class, IFlowNodeConfigForm::class, IFlowNodeRequiresRight::class]
		);
		$node->method('configKeys')->willReturn(['b' => 'second', 'a' => 'first']);
		$node->method('configForm')->willReturn([['key' => 'a']]);
		$node->method('requiredRight')->with(config: [])->willReturn('flows.admin');

		$entry = $this->entries()->of(node: $node, id: 'x.y');

		$this->assertSame(['second', 'first'], $entry['configKeys']);
		$this->assertSame([['key' => 'a']], $entry['configForm']);
		$this->assertSame('flows.admin', $entry['requiresRight']);
	}//end testTheConfigSurfaceAndTheRequiredRightAreAdded()

	/**
	 * A node id that other ids were renamed to lists those old ids as aliases.
	 *
	 * @return void
	 */
	public function testARenamedNodeListsItsOldIdsAsAliases(): void {
		$renamed = \OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface::RENAMED_TYPES;
		$this->assertNotEmpty($renamed);
		$new = (string)reset($renamed);
		$old = array_keys(array_filter($renamed, static fn (string $to): bool => ($to === $new)));

		$entry = $this->entries()->of(node: $this->createMock(IFlowNode::class), id: $new);

		$this->assertSame($old, $entry['aliases']);
	}//end testARenamedNodeListsItsOldIdsAsAliases()
}//end class
