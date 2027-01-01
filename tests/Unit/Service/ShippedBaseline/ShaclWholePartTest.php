<?php

/**
 * The shacl block is one part for the shipped-baseline guard.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use OCA\OpenRegister\Service\ShippedBaseline\DescriptorRevisions;
use OCA\OpenRegister\Service\ShippedBaseline\DivergenceComparator;
use OCA\OpenRegister\Service\ShippedBaseline\GuardedAnnotations;
use OCA\OpenRegister\Service\ShippedBaseline\GuardedDescriptorMerge;
use PHPUnit\Framework\TestCase;

/**
 * An app's shipped shapes and a local attachment never merge key by key (design 3.3).
 */
class ShaclWholePartTest extends TestCase {

	/**
	 * A shacl block with one slice.
	 *
	 * @param string $mode  The mode.
	 * @param string $title The slice title.
	 *
	 * @return array<string, mixed> The block.
	 */
	private static function shacl(string $mode, string $title): array {
		return [
			'mode' => $mode,
			'neighbourDepth' => 0,
			'shapes' => [['uuid' => 'a', 'title' => $title, 'format' => 'turtle', 'body' => '@prefix sh: <http://www.w3.org/ns/shacl#> .']],
		];
	}//end shacl()

	/**
	 * The block is read from the stored configuration with the annotations, and a maintained key is not.
	 *
	 * @return void
	 */
	public function testTheShaclBlockIsAGuardedPart(): void {
		$stored = ['shacl' => self::shacl(mode: 'warn', title: 'Zaak'), 'objectNameField' => 'title'];

		$read = (new GuardedAnnotations())->ofStored(configuration: $stored);

		$this->assertSame(expected: ['shacl' => $stored['shacl']], actual: $read);
	}//end testTheShaclBlockIsAGuardedPart()

	/**
	 * Flattening stops at configuration.shacl: the block is one leaf, other configuration keys still split.
	 *
	 * @return void
	 */
	public function testTheShaclBlockFlattensToOneLeaf(): void {
		$block = self::shacl(mode: 'enforce', title: 'Zaak');

		$parts = (new DescriptorParts())->flatten(descriptor: [
			'configuration' => [
				'shacl' => $block,
				'x-openregister-card' => ['title' => 'naam'],
			],
		]);

		$this->assertSame(expected: ['configuration.shacl', 'configuration.x-openregister-card.title'], actual: array_keys($parts));
		$this->assertSame(expected: $block, actual: $parts['configuration.shacl']);
		$this->assertSame(expected: ['configuration' => ['shacl' => $block, 'x-openregister-card' => ['title' => 'naam']]], actual: (new DescriptorParts())->unflatten(parts: $parts));
	}//end testTheShaclBlockFlattensToOneLeaf()

	/**
	 * A local mode change and an upstream slice change are one conflict on the whole block, and the local block stands.
	 *
	 * @return void
	 */
	public function testLocalAndUpstreamChangesToTheBlockConflictWhole(): void {
		$parts = new DescriptorParts();
		$merge = new GuardedDescriptorMerge(parts: $parts, comparator: new DivergenceComparator(parts: $parts));

		$baseline = ['configuration' => ['shacl' => self::shacl(mode: 'enforce', title: 'Zaak')]];
		$live     = ['configuration' => ['shacl' => self::shacl(mode: 'warn', title: 'Zaak')]];
		$incoming = ['configuration' => ['shacl' => self::shacl(mode: 'enforce', title: 'Zaak v2')]];

		$result = $merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $live, incoming: $incoming));

		$this->assertCount(expectedCount: 1, haystack: $result['conflicts']);
		$this->assertSame(expected: 'configuration.shacl', actual: $result['conflicts'][0]['path']);
		$this->assertSame(expected: 'Zaak v2', actual: $result['conflicts'][0]['shipped']['shapes'][0]['title']);
		$this->assertSame(expected: $live['configuration']['shacl'], actual: $result['conflicts'][0]['live']);
	}//end testLocalAndUpstreamChangesToTheBlockConflictWhole()

	/**
	 * An upstream change to a block nobody touched locally is taken whole.
	 *
	 * @return void
	 */
	public function testAnUntouchedBlockTakesTheShippedOneWhole(): void {
		$parts = new DescriptorParts();
		$merge = new GuardedDescriptorMerge(parts: $parts, comparator: new DivergenceComparator(parts: $parts));

		$baseline = ['configuration' => ['shacl' => self::shacl(mode: 'enforce', title: 'Zaak')]];
		$incoming = ['configuration' => ['shacl' => self::shacl(mode: 'enforce', title: 'Zaak v2')]];

		$result = $merge->mergeRevisions(revisions: new DescriptorRevisions(baseline: $baseline, live: $baseline, incoming: $incoming));

		$this->assertSame(expected: [], actual: $result['conflicts']);
		$this->assertContains(needle: 'configuration.shacl', haystack: $result['applied']);
	}//end testAnUntouchedBlockTakesTheShippedOneWhole()
}//end class
