<?php

/**
 * A dot path and its value, one level further down.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetPathValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/example-sets/spec.md
 */
#[CoversClass(ExampleSetPathValue::class)]
class ExampleSetPathValueTest extends TestCase {

	public function testItKeepsThePathAndTheValueItWasGiven(): void {
		$value = new ExampleSetPathValue(path: 'address.city', value: 'Utrecht');

		$this->assertSame('address.city', $value->path);
		$this->assertSame('Utrecht', $value->value);
	}

	public function testBelowKeepsTheValueUnderTheGivenRestOfThePath(): void {
		$payload = ['a' => [1, 2]];
		$value   = new ExampleSetPathValue(path: 'address.city', value: $payload);

		$below = $value->below('city');

		$this->assertSame('city', $below->path);
		$this->assertSame($payload, $below->value);
	}

	public function testBelowGivesANewValueAndLeavesTheOriginalAlone(): void {
		$value = new ExampleSetPathValue(path: 'a.b', value: null);

		$below = $value->below('b');

		$this->assertNotSame($value, $below);
		$this->assertSame('a.b', $value->path);
		$this->assertNull($below->value);
	}
}
