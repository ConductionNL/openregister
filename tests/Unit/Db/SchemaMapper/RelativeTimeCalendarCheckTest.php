<?php

/**
 * RelativeTimeCalendarCheck: which `$age` conditions refuse a schema save, and when the evaluation is built.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\RelativeTimeCalendarCheck;
use OCA\OpenRegister\Service\Rules\AdministeredValidations;
use OCA\OpenRegister\Service\Rules\RelativeTimeEvaluation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the refusal message, the depth-first search for the first refusal and the lazy evaluation.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\RelativeTimeCalendarCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\SchemaMapper\NamedConditionCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rules\DeclaredRuleDescriptors::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rules\RuleDescriptor::class)]
class RelativeTimeCalendarCheckTest extends TestCase {

	/**
	 * A schema whose administered validations carry these conditions.
	 *
	 * @param array<string, mixed> $conditions Condition per validation key.
	 *
	 * @return Schema
	 */
	private function schema(array $conditions): Schema {
		$validations = [];
		foreach ($conditions as $key => $condition) {
			$validations[$key] = ['condition' => $condition, 'message' => 'm'];
		}

		$schema = new Schema();
		$schema->setSlug('case');
		$schema->setConfiguration([AdministeredValidations::ANNOTATION => $validations]);

		return $schema;
	}//end schema()

	/**
	 * An evaluation that refuses the `$age` nodes whose unit is `bad`, recording what it was asked.
	 *
	 * @param array<int, mixed> $asked Receives every node asked about.
	 *
	 * @return RelativeTimeEvaluation
	 */
	private function evaluation(array &$asked): RelativeTimeEvaluation {
		$time = $this->createMock(RelativeTimeEvaluation::class);
		$time->method('refusalAtSave')->willReturnCallback(
			static function (mixed $node) use (&$asked): ?string {
				$asked[] = $node;
				$unit = ($node['$age']['unit'] ?? '');
				if ($unit === 'bad' || $unit === 'worse') {
					return 'unit ' . $unit;
				}

				return null;
			}
		);

		return $time;
	}//end evaluation()

	/**
	 * Without conditions or without an evaluation nothing is checked, and a deferred evaluation is never built.
	 *
	 * @return void
	 */
	public function testNothingToCheck(): void {
		$built = 0;
		$deferred = static function () use (&$built): never {
			$built++;
			throw new Exception('must not be built');
		};

		(new RelativeTimeCalendarCheck($deferred))->check($this->schema([]));
		(new RelativeTimeCalendarCheck(null))->check($this->schema(['a' => ['$age' => ['unit' => 'bad']]]));

		$this->assertSame(0, $built);
	}

	/**
	 * Conditions without a refused `$age` pass; non-array leaves are skipped.
	 *
	 * @return void
	 */
	public function testAcceptedConditionsPass(): void {
		$asked = [];
		$check = new RelativeTimeCalendarCheck($this->evaluation($asked));
		$check->check($this->schema(['a' => ['and' => [true, ['$age' => ['unit' => 'days']], 'x']], 'b' => 'plain']));

		$this->assertSame([['$age' => ['unit' => 'days']]], $asked);
	}

	/**
	 * The first refused `$age`, depth first, names where it sits; a deferred evaluation is built once.
	 *
	 * @return void
	 */
	public function testFirstRefusalIsThrown(): void {
		$asked = [];
		$built = 0;
		$time = $this->evaluation($asked);
		$deferred = static function () use (&$built, $time): RelativeTimeEvaluation {
			$built++;
			return $time;
		};

		$schema = $this->schema(
			[
				'a' => ['or' => [['and' => [['$age' => ['unit' => 'days']], ['$age' => ['unit' => 'bad']]]], ['$age' => ['unit' => 'worse']]]],
				'b' => ['$age' => ['unit' => 'worse']],
			]
		);

		try {
			(new RelativeTimeCalendarCheck($deferred))->check($schema);
			$this->fail('expected a refusal');
		} catch (Exception $e) {
			$this->assertMatchesRegularExpression('/^\$age: ".+:a": unit bad$/', $e->getMessage());
		}

		$this->assertSame(1, $built);
		$this->assertSame([['$age' => ['unit' => 'days']], ['$age' => ['unit' => 'bad']]], $asked);
	}

	/**
	 * A node holding `$age` is answered as a whole; its own children are not searched.
	 *
	 * @return void
	 */
	public function testAgeNodeIsNotSearchedFurther(): void {
		$asked = [];
		$node = ['$age' => ['unit' => 'days'], 'nested' => ['$age' => ['unit' => 'bad']]];
		(new RelativeTimeCalendarCheck($this->evaluation($asked)))->check($this->schema(['a' => $node]));

		$this->assertSame([$node], $asked);
	}
}//end class
