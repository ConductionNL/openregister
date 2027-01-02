<?php

/**
 * RouterNodeOutputTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\RouterNode;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The output a router step selects for one item: the first rule whose condition holds,
 * else the configured default, else none.
 *
 * @spec exclude unit test of RouterNode's private branch choice, split out for the unit-size bound
 */
class RouterNodeOutputTest extends TestCase {

	/**
	 * The output the router selects for a configuration and an item's data.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 * @param array<string, mixed> $data   The item's data.
	 *
	 * @return string|null
	 */
	private static function outputFor(array $config, array $data): ?string {
		$router = (new ReflectionClass(RouterNode::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(RouterNode::class, 'outputFor'))->invoke($router, $config, $data);
	}

	private const RULES = [
		'rules' => [
			['output' => 'big', 'condition' => ['>' => [['var' => 'amount'], 100]]],
			['output' => 'small', 'condition' => ['<=' => [['var' => 'amount'], 100]]],
		],
	];

	public function testTheFirstRuleWhoseConditionHoldsIsChosen(): void {
		$this->assertSame('big', self::outputFor(self::RULES, ['amount' => 500]));
		$this->assertSame('small', self::outputFor(self::RULES, ['amount' => 5]));
	}

	public function testARuleWithoutAnOutputIsSkipped(): void {
		$config = ['rules' => [['output' => '  ', 'condition' => true], ['output' => 'next', 'condition' => true]]];

		$this->assertSame('next', self::outputFor($config, []));
	}

	public function testTheDefaultIsChosenWhenNoRuleHolds(): void {
		$config = self::RULES + ['default' => ' fallback '];

		$this->assertSame('fallback', self::outputFor(['rules' => [['output' => 'never', 'condition' => false]], 'default' => ' fallback '], []));
		$this->assertSame('big', self::outputFor($config, ['amount' => 101]));
	}

	public function testNothingIsChosenWithoutAMatchingRuleOrADefault(): void {
		$this->assertNull(self::outputFor(['rules' => [['output' => 'never', 'condition' => false]]], []));
		$this->assertNull(self::outputFor(['rules' => [], 'default' => '   '], []));
	}
}//end class
