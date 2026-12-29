<?php

/**
 * Tests for why a contributed leaf is skipped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/app-leaf-provider-registration/specs/leaf-provider-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCA\OpenRegister\Service\Integration\LeafIdentity;
use OCA\OpenRegister\Service\Integration\LeafRefusal;
use OCA\OpenRegister\Service\Integration\LeafRendering;
use PHPUnit\Framework\TestCase;

/**
 * Tests for LeafRefusal.
 */
class LeafRefusalTest extends TestCase {

	/**
	 * A leaf with this id, these kinds and this render mode.
	 *
	 * @param string             $id         The leaf id.
	 * @param array<int, string> $kinds      The declared kinds.
	 * @param string             $renderMode The declared render mode.
	 *
	 * @return LeafDescriptor The leaf.
	 */
	private function leaf(
		string $id='acme-tab',
		array $kinds=[LeafDescriptor::KIND_RENDER_SURFACE],
		string $renderMode=LeafDescriptor::RENDER_MODE_COMPONENT
	): LeafDescriptor {
		return new LeafDescriptor(
			identity: new LeafIdentity(id: $id, label: 'Tab', icon: 'Cube'),
			kinds: $kinds,
			rendering: new LeafRendering(renderMode: $renderMode)
		);
	}//end leaf()

	/**
	 * A sound leaf is kept.
	 *
	 * @return void
	 */
	public function testASoundLeafIsKept(): void {
		$this->assertNull(actual: (new LeafRefusal())->forLeaf(descriptor: $this->leaf(), provider: null));
	}//end testASoundLeafIsKept()

	/**
	 * An id that is not kebab-case is refused by name, before anything else is judged.
	 *
	 * @return void
	 */
	public function testAnIdThatIsNotKebabCaseIsRefusedFirst(): void {
		$refusal = (new LeafRefusal())->forLeaf(descriptor: $this->leaf(id: 'Acme_Tab', kinds: []), provider: null);

		$this->assertSame(expected: '[LeafRegistry] leaf id "Acme_Tab" is not kebab-case — skipping', actual: $refusal);
	}//end testAnIdThatIsNotKebabCaseIsRefusedFirst()

	/**
	 * A leaf without kinds is refused.
	 *
	 * @return void
	 */
	public function testALeafWithoutKindsIsRefused(): void {
		$refusal = (new LeafRefusal())->forLeaf(descriptor: $this->leaf(kinds: []), provider: null);

		$this->assertSame(expected: '[LeafRegistry] leaf "acme-tab" declares no kinds — skipping', actual: $refusal);
	}//end testALeafWithoutKindsIsRefused()

	/**
	 * Unknown kinds are named in the refusal.
	 *
	 * @return void
	 */
	public function testUnknownKindsAreNamed(): void {
		$refusal = (new LeafRefusal())->forLeaf(
			descriptor: $this->leaf(kinds: [LeafDescriptor::KIND_RENDER_SURFACE, 'teleporter', 'oracle']),
			provider: null
		);

		$this->assertSame(
			expected: '[LeafRegistry] leaf "acme-tab" declares unknown kind(s) "teleporter, oracle" — skipping',
			actual: $refusal
		);
	}//end testUnknownKindsAreNamed()

	/**
	 * An unknown render mode is named in the refusal.
	 *
	 * @return void
	 */
	public function testAnUnknownRenderModeIsNamed(): void {
		$refusal = (new LeafRefusal())->forLeaf(descriptor: $this->leaf(renderMode: 'hologram'), provider: null);

		$this->assertSame(
			expected: '[LeafRegistry] leaf "acme-tab" declares unknown renderMode "hologram" — skipping',
			actual: $refusal
		);
	}//end testAnUnknownRenderModeIsNamed()

	/**
	 * A data-provider leaf needs a provider; with one it is kept.
	 *
	 * @return void
	 */
	public function testADataProviderLeafNeedsAProvider(): void {
		$leaf    = $this->leaf(kinds: [LeafDescriptor::KIND_DATA_PROVIDER]);
		$refusal = new LeafRefusal();

		$this->assertSame(
			expected: '[LeafRegistry] leaf "acme-tab" declares the data-provider kind but supplied no provider — skipping',
			actual: $refusal->forLeaf(descriptor: $leaf, provider: null)
		);
		$this->assertNull(actual: $refusal->forLeaf(descriptor: $leaf, provider: $this->createMock(originalClassName: IntegrationProvider::class)));
	}//end testADataProviderLeafNeedsAProvider()
}//end class
