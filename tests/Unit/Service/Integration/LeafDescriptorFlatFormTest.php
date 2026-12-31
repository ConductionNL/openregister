<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Integration\LeafAvailability;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCA\OpenRegister\Service\Integration\LeafIdentity;
use OCA\OpenRegister\Service\Integration\LeafRendering;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The flat named arguments the apps' leaf listeners call `new LeafDescriptor()` with
 * (hermiq, decidiq, decidesk, portaliq) build the same descriptor as the value objects
 * (a-leaf-that-cannot-render-refuses-to-register 3.1). Without them each call threw
 * "Unknown named parameter $id", the apps caught it, and their leaves never registered.
 */
#[CoversClass(\OCA\OpenRegister\Service\Integration\LeafDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\LeafIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\LeafAvailability::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\LeafRendering::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ReleasedArguments::class)]
final class LeafDescriptorFlatFormTest extends TestCase {

	public function testHermiqsCallBuildsTheSameDescriptorAsTheValueObjects(): void {
		$surfaces = ['user-dashboard', 'app-dashboard', 'detail-page', 'single-entity'];
		$flat     = new LeafDescriptor(
			id: 'agent',
			label: 'Agent',
			icon: 'Creation',
			kinds: [LeafDescriptor::KIND_RENDER_SURFACE, LeafDescriptor::KIND_AGENT_RUNNER],
			requiredApp: 'hermiq',
			group: 'workflow',
			surfaces: $surfaces,
		);
		$objects  = new LeafDescriptor(
			identity: new LeafIdentity(id: 'agent', label: 'Agent', icon: 'Creation', group: 'workflow'),
			kinds: [LeafDescriptor::KIND_RENDER_SURFACE, LeafDescriptor::KIND_AGENT_RUNNER],
			availability: new LeafAvailability(requiredApp: 'hermiq'),
			rendering: new LeafRendering(surfaces: $surfaces),
		);

		$this->assertSame($objects->toArray(), $flat->toArray());
		$this->assertSame('agent', $flat->getId());
		$this->assertSame('hermiq', $flat->getRequiredApp());
		$this->assertSame($surfaces, $flat->getSurfaces());
	}

	public function testDecidiqsMountModeAndReferenceTypeArrive(): void {
		$flat = new LeafDescriptor(
			id: 'decidesk-decisions',
			label: 'Besluitvorming',
			icon: 'Gavel',
			kinds: [LeafDescriptor::KIND_RENDER_SURFACE],
			requiredApp: 'decidiq',
			group: 'workflow',
			surfaces: ['detail-page'],
			referenceType: 'decision',
			renderMode: LeafDescriptor::RENDER_MODE_MOUNT,
			loadStrategy: LeafDescriptor::LOADS_VIA_OWN_SCRIPT,
		);

		$this->assertSame(LeafDescriptor::RENDER_MODE_MOUNT, $flat->getRenderMode());
		$this->assertSame('decision', $flat->getReferenceType());
		$this->assertSame(LeafDescriptor::LOADS_VIA_OWN_SCRIPT, $flat->getLoadStrategy());
		$this->assertFalse($flat->claimsSharedEntry());
	}

	public function testAValueObjectWinsOverTheFlatFieldsOfItsFace(): void {
		$descriptor = new LeafDescriptor(
			identity: new LeafIdentity(id: 'from-identity', label: 'Identity', icon: 'Star'),
			kinds: [LeafDescriptor::KIND_DATA_PROVIDER],
			id: 'from-flat',
		);

		$this->assertSame('from-identity', $descriptor->getId());
	}

	public function testNeitherAnIdentityNorAnIdIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		new LeafDescriptor(kinds: [LeafDescriptor::KIND_DATA_PROVIDER], label: 'No id', icon: 'Star');
	}
}
