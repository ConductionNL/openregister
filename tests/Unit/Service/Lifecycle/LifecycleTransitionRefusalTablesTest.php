<?php

/**
 * The refusal tables LifecycleTransitionOptionsValidator reads from lifecycle-transition-refusals.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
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

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionOptionsValidator;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the tables moved out of LifecycleTransitionOptionsValidator unchanged, no capability of their own
 */
class LifecycleTransitionRefusalTablesTest extends TestCase {

	/**
	 * Read one table through the validator's own reader.
	 *
	 * @param string $name The table.
	 *
	 * @return array<string, string> The table.
	 */
	private static function refusals(string $name): array {
		$reader = new ReflectionMethod(LifecycleTransitionOptionsValidator::class, 'refusals');

		return $reader->invoke(null, $name);
	}

	public function testBothRulesAreRefusedForTheSameThreeProblems(): void {
		$this->assertSame(['scalar', 'empty', 'invalid'], array_keys(self::refusals('conditionRefusals')));
		$this->assertSame(['scalar', 'empty', 'invalid'], array_keys(self::refusals('autoWhenRefusals')));
	}

	public function testEveryRefusalNamesTheTransitionOnceAndItsKey(): void {
		foreach (['conditionRefusals' => '`condition`', 'autoWhenRefusals' => '`autoWhen`'] as $name => $key) {
			foreach (self::refusals($name) as $problem => $format) {
				$this->assertStringStartsWith('Transition "%s" ' . $key, $format, $name . '.' . $problem);
				$this->assertSame(1, substr_count($format, '%s'), $name . '.' . $problem);
			}
		}
	}
}
