<?php

/**
 * Why a leaf descriptor is refused before it registers: its id, its kinds, its
 * render mode, or a data-provider kind without a provider. The first refusal wins.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCA\OpenRegister\Service\Integration\LeafRefusals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LeafRefusals::class)]
final class LeafRefusalsTest extends TestCase {

	/**
	 * A leaf descriptor in the flat form the apps' listeners use.
	 *
	 * @param string             $id    The leaf id.
	 * @param array<int, string> $kinds The kinds.
	 * @param array<string, mixed> $more Further flat arguments.
	 *
	 * @return LeafDescriptor
	 */
	private static function leaf(string $id, array $kinds, array $more=[]): LeafDescriptor {
		return new LeafDescriptor(...(['id' => $id, 'label' => 'Leaf', 'icon' => 'Leaf', 'kinds' => $kinds] + $more));
	}//end leaf()

	/**
	 * A well-formed render leaf is not refused.
	 *
	 * @return void
	 */
	public function testAWellFormedLeafIsNotRefused(): void {
		$refusal = (new LeafRefusals())->refusalForLeaf(
			descriptor: self::leaf(id: 'my-leaf', kinds: [LeafDescriptor::KIND_RENDER_SURFACE]),
			provider: null
		);

		$this->assertNull($refusal);
	}//end testAWellFormedLeafIsNotRefused()

	/**
	 * Each check refuses with the line that names its fault, and the id check comes first.
	 *
	 * @return void
	 */
	public function testEachFaultIsNamedAndTheFirstWins(): void {
		$refusals = new LeafRefusals();

		$this->assertStringContainsString(
			'is not kebab-case',
			(string)$refusals->refusalForLeaf(descriptor: self::leaf(id: 'My_Leaf', kinds: ['nonsense']), provider: null)
		);
		$this->assertStringContainsString(
			'declares no kinds',
			(string)$refusals->refusalForLeaf(descriptor: self::leaf(id: 'my-leaf', kinds: []), provider: null)
		);
		$this->assertStringContainsString(
			'unknown kind(s) "nonsense"',
			(string)$refusals->refusalForLeaf(descriptor: self::leaf(id: 'my-leaf', kinds: ['nonsense']), provider: null)
		);
		$this->assertStringContainsString(
			'unknown renderMode "sideways"',
			(string)$refusals->refusalForLeaf(
				descriptor: self::leaf(id: 'my-leaf', kinds: [LeafDescriptor::KIND_RENDER_SURFACE], more: ['renderMode' => 'sideways']),
				provider: null
			)
		);
	}//end testEachFaultIsNamedAndTheFirstWins()

	/**
	 * A data-provider leaf needs a provider.
	 *
	 * @return void
	 */
	public function testADataProviderLeafNeedsAProvider(): void {
		$refusals = new LeafRefusals();
		$leaf     = self::leaf(id: 'data-leaf', kinds: [LeafDescriptor::KIND_DATA_PROVIDER]);

		$this->assertStringContainsString('supplied no provider', (string)$refusals->refusalForLeaf(descriptor: $leaf, provider: null));
		$this->assertNull($refusals->refusalForLeaf(descriptor: $leaf, provider: $this->createMock(IntegrationProvider::class)));
	}//end testADataProviderLeafNeedsAProvider()
}//end class
