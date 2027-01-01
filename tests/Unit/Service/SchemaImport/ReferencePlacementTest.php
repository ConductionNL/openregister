<?php

/**
 * Tests for placing the decided references of an imported schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\Ref\ReferencePlan;
use OCA\OpenRegister\Service\SchemaImport\ReferencePlacement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A bound reference becomes a relation property; every other reference is listed as skipped, by name.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
#[CoversClass(ReferencePlacement::class)]
#[UsesClass(ReferencePlan::class)]
final class ReferencePlacementTest extends TestCase {

	/**
	 * Bound references become relation properties by name: a single one, or an array of them.
	 *
	 * @return void
	 */
	public function testBoundReferencesBecomeRelationProperties(): void {
		$plan = new ReferencePlan(
			[
				'owner' => ['mode' => 'bound', 'schema' => 'person'],
				'https://example.org/address.json' => ['mode' => 'bound', 'schema' => 'address'],
			]
		);

		$placed = (new ReferencePlacement())->place(
			[
				['property' => 'owner', 'title' => 'Owner'],
				['property' => 'addresses', 'resolvedUrl' => 'https://example.org/address.json', 'array' => true, 'title' => 'Addresses'],
			],
			$plan
		);

		self::assertSame([], $placed['skipped']);
		self::assertSame('person', $placed['properties']['owner']['$ref']);
		self::assertSame('Owner', $placed['properties']['owner']['title']);
		self::assertSame('array', $placed['properties']['addresses']['type']);
		self::assertSame('address', $placed['properties']['addresses']['items']['$ref']);
	}//end testBoundReferencesBecomeRelationProperties()

	/**
	 * Imported, inline, undecided and incomplete references are skipped with the not-in-batch reason.
	 *
	 * @return void
	 */
	public function testReferencesThatAreNotBoundAreSkipped(): void {
		$plan = new ReferencePlan(
			[
				'a' => ['mode' => 'imported'],
				'b' => ['mode' => 'inline'],
				'c' => ['mode' => 'bound', 'schema' => ''],
			]
		);

		$placed = (new ReferencePlacement())->place(
			[['property' => 'a'], ['property' => 'b'], ['property' => 'c'], ['property' => 'd']],
			$plan
		);

		self::assertSame([], $placed['properties']);
		self::assertSame(['a', 'b', 'c', 'd'], array_column($placed['skipped'], 'reference'));
		self::assertSame([ReferencePlacement::NOT_IN_BATCH], array_values(array_unique(array_column($placed['skipped'], 'reason'))));
	}//end testReferencesThatAreNotBoundAreSkipped()

	/**
	 * A skipped reference is named by its resolved URL, else its ref, else its property, else nothing.
	 *
	 * @return void
	 */
	public function testASkippedReferenceIsNamedByUrlThenRefThenProperty(): void {
		$placed = (new ReferencePlacement())->place(
			[
				['resolvedUrl' => 'https://example.org/a.json', 'ref' => '#/a', 'property' => 'a'],
				['resolvedUrl' => '', 'ref' => '#/b', 'property' => 'b'],
				['ref' => 7, 'property' => 'c'],
				[],
			],
			new ReferencePlan([])
		);

		self::assertSame(['https://example.org/a.json', '#/b', 'c', ''], array_column($placed['skipped'], 'reference'));
	}//end testASkippedReferenceIsNamedByUrlThenRefThenProperty()
}//end class
