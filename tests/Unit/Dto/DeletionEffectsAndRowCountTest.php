<?php

/**
 * Unit tests for the deletion effects and streamed row count DTOs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Dto
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Dto;

use Error;
use OCA\OpenRegister\Dto\DeletionEffects;
use OCA\OpenRegister\Dto\StreamedRowCount;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The DTOs carry their values unchanged and cannot be altered afterwards.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(DeletionEffects::class)]
#[CoversClass(StreamedRowCount::class)]
class DeletionEffectsAndRowCountTest extends TestCase {

	public function testDeletionEffectsDefaultToNoTargets(): void {
		$effects = new DeletionEffects();

		$this->assertSame([], $effects->cascadeTargets);
		$this->assertSame([], $effects->nullifyTargets);
		$this->assertSame([], $effects->defaultTargets);
	}//end testDeletionEffectsDefaultToNoTargets()

	public function testDeletionEffectsKeepEachTargetListApart(): void {
		$effects = new DeletionEffects(
			cascadeTargets: ['a'],
			nullifyTargets: ['b', 'c'],
			defaultTargets: ['d'],
		);

		$this->assertSame(['a'], $effects->cascadeTargets);
		$this->assertSame(['b', 'c'], $effects->nullifyTargets);
		$this->assertSame(['d'], $effects->defaultTargets);
	}//end testDeletionEffectsKeepEachTargetListApart()

	public function testDeletionEffectsCannotBeChanged(): void {
		$effects = new DeletionEffects(['a']);

		$this->expectException(Error::class);
		$effects->cascadeTargets = [];
	}//end testDeletionEffectsCannotBeChanged()

	public function testStreamedRowCountNamesRequestedAndAccounted(): void {
		$count = new StreamedRowCount(10, 7);

		$this->assertSame(10, $count->requested);
		$this->assertSame(7, $count->accounted);
	}//end testStreamedRowCountNamesRequestedAndAccounted()

	public function testStreamedRowCountCannotBeChanged(): void {
		$count = new StreamedRowCount(1, 1);

		$this->expectException(Error::class);
		$count->accounted = 0;
	}//end testStreamedRowCountCannotBeChanged()
}//end class
