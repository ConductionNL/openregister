<?php

/**
 * Unit tests for LifecycleEdgeShape.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeShape;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgesOptionsCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins how one edge is read through the declared key names and defaults.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(LifecycleEdgeShape::class)]
final class LifecycleEdgeShapeTest extends TestCase {

	/**
	 * A shape whose `from`, `to` and `id` live under other property names.
	 *
	 * @param array<string, mixed> $defaults The defaults.
	 *
	 * @return LifecycleEdgeShape
	 */
	private static function shape(array $defaults = []): LifecycleEdgeShape {
		$keys = ['from' => 'van', 'to' => 'naar', 'id' => 'actie'];
		foreach (LifecycleEdgesOptionsCheck::DEFAULTABLE_KEYS as $key) {
			$keys[$key] = $key;
		}

		return new LifecycleEdgeShape(keys: $keys, defaults: $defaults);
	}//end shape()

	/**
	 * An edge key is read under its declared property name, null when absent.
	 *
	 * @return void
	 */
	public function testAKeyIsReadUnderItsDeclaredName(): void {
		$edge = ['van' => 'open', 'from' => 'ignored'];

		$this->assertSame('open', self::shape()->valueOf(edge: $edge, key: 'from'));
		$this->assertNull(self::shape()->valueOf(edge: $edge, key: 'to'));
	}//end testAKeyIsReadUnderItsDeclaredName()

	/**
	 * The edge's own option wins over the default; a default fills a key the edge lacks.
	 *
	 * @return void
	 */
	public function testAnEdgeOptionWinsOverItsDefault(): void {
		$key = LifecycleEdgesOptionsCheck::DEFAULTABLE_KEYS[0];
		$shape = self::shape(defaults: [$key => 'default']);

		$this->assertSame([$key => 'own'], $shape->optionsOf(edge: [$key => 'own']));
		$this->assertSame([$key => 'default'], $shape->optionsOf(edge: []));
		$this->assertSame([], self::shape()->optionsOf(edge: []));
	}//end testAnEdgeOptionWinsOverItsDefault()

	/**
	 * The id names the edge; without a usable id the position does.
	 *
	 * @return void
	 */
	public function testTheIdOrThePositionNamesTheEdge(): void {
		$shape = self::shape();

		$this->assertSame('sluiten', $shape->idOf(edge: ['actie' => 'sluiten'], position: 3));
		$this->assertSame('7', $shape->idOf(edge: ['actie' => 7], position: 3));
		$this->assertSame('edge-3', $shape->idOf(edge: ['actie' => ''], position: 3));
		$this->assertSame('edge-4', $shape->idOf(edge: 'not an edge', position: 4));
	}//end testTheIdOrThePositionNamesTheEdge()
}//end class
