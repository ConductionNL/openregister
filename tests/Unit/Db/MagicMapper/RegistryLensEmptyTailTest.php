<?php

/**
 * Tail test for RegistryLens: a lens that asks for nothing narrows nothing.
 *
 * With neither a state nor a moment, the condition is the always-true `1 = 1`
 * and no value is bound.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-subscription-state-and-freshness-are-query-lenses
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\RegistryLens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RegistryLens::class)]
final class RegistryLensEmptyTailTest extends TestCase {

	public function testALensAskingForNothingIsAlwaysTrueAndBindsNothing(): void {
		$bound = [];
		$condition = (new RegistryLens())->condition(
			['states' => null, 'updatedBefore' => null],
			't.uuid',
			static function (mixed $value, bool $isList) use (&$bound): string {
				$bound[] = $value;
				return ':p' . count($bound);
			}
		);

		$this->assertSame('1 = 1', $condition);
		$this->assertSame([], $bound);
	}
}
