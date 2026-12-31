<?php

/**
 * Direct tests for DescriptorParts::unflatten(): dotted paths back into a nested descriptor.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\DescriptorPath::class)]
final class DescriptorPartsUnflattenTest extends TestCase {

	/**
	 * No parts give an empty descriptor.
	 *
	 * @return void
	 */
	public function testNoPartsGiveAnEmptyDescriptor(): void {
		$this->assertSame([], (new DescriptorParts())->unflatten([]));
	}//end testNoPartsGiveAnEmptyDescriptor()

	/**
	 * Dotted paths nest; siblings share their parent; a top-level key stays flat.
	 *
	 * @return void
	 */
	public function testDottedPathsNestUnderASharedParent(): void {
		$descriptor = (new DescriptorParts())->unflatten(
			[
				'title'                  => 'Zaken',
				'properties.naam.type'   => 'string',
				'properties.naam.title'  => 'Naam',
				'properties.leeftijd'    => ['integer', 'null'],
			]
		);

		$this->assertSame(
			[
				'title'      => 'Zaken',
				'properties' => [
					'naam'     => ['type' => 'string', 'title' => 'Naam'],
					'leeftijd' => ['integer', 'null'],
				],
			],
			$descriptor
		);
	}//end testDottedPathsNestUnderASharedParent()

	/**
	 * A scalar met on the way down is replaced by a nested array, so the deeper path wins.
	 *
	 * @return void
	 */
	public function testAScalarOnThePathIsReplacedByTheDeeperPart(): void {
		$descriptor = (new DescriptorParts())->unflatten(['a' => 'flat', 'a.b' => 1]);

		$this->assertSame(['a' => ['b' => 1]], $descriptor);
	}//end testAScalarOnThePathIsReplacedByTheDeeperPart()

	/**
	 * A later shorter path overwrites the branch built before it.
	 *
	 * @return void
	 */
	public function testALaterShorterPathOverwritesTheBranch(): void {
		$descriptor = (new DescriptorParts())->unflatten(['a.b' => 1, 'a' => 'flat']);

		$this->assertSame(['a' => 'flat'], $descriptor);
	}//end testALaterShorterPathOverwritesTheBranch()

	/**
	 * Integer keys become string segments that PHP stores as integer keys again.
	 *
	 * @return void
	 */
	public function testIntegerKeysRoundTrip(): void {
		$descriptor = (new DescriptorParts())->unflatten([0 => 'x', '1.2' => 'y']);

		$this->assertSame([0 => 'x', 1 => [2 => 'y']], $descriptor);
	}//end testIntegerKeysRoundTrip()

	/**
	 * Unflatten undoes flatten for a nested descriptor (values come back normalised).
	 *
	 * @return void
	 */
	public function testUnflattenUndoesFlatten(): void {
		$parts      = new DescriptorParts();
		$descriptor = [
			'slug'          => 'zaak',
			'authorization' => ['read' => ['medewerkers', 'beheer'], 'create' => []],
			'configuration' => ['objectNameField' => 'naam', 'deep' => ['er' => ['still' => true]]],
		];

		$this->assertSame($parts->normalise($descriptor), $parts->normalise($parts->unflatten($parts->flatten($descriptor))));
	}//end testUnflattenUndoesFlatten()

	/**
	 * The references used while walking do not leak: a part after a nested one lands at the top.
	 *
	 * @return void
	 */
	public function testTheCursorIsResetForEveryPart(): void {
		$descriptor = (new DescriptorParts())->unflatten(['a.b.c' => 1, 'd' => 2, 'a.e' => 3]);

		$this->assertSame(['a' => ['b' => ['c' => 1], 'e' => 3], 'd' => 2], $descriptor);
	}//end testTheCursorIsResetForEveryPart()
}//end class
