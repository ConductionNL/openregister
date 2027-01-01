<?php

/**
 * A created clause filter compares both sides as the field's declared type.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison::class)]
final class NotificationTriggerMatcherTypeAwareTest extends TestCase {

	/**
	 * Filter, declared types, created object, whether the rule fires.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, mixed>, 3: bool}>
	 */
	public static function cases(): array {
		$empty = ['field' => 'ref', 'operator' => 'notIn', 'values' => ['']];
		$code = ['field' => 'code', 'operator' => 'equals', 'value' => 400];
		$flag = ['field' => 'urgent', 'operator' => 'equals', 'value' => true];
		$inScalar = ['field' => 'code', 'operator' => 'in', 'values' => 400];
		$notInScalar = ['field' => 'code', 'operator' => 'notIn', 'values' => 400];

		return [
			'string: a missing field reads as empty' => [$empty, ['ref' => 'string'], [], false],
			'string: null reads as empty' => [$empty, ['ref' => 'string'], ['ref' => null], false],
			'string: a value is not empty' => [$empty, ['ref' => 'string'], ['ref' => 'Q-1'], true],
			'string: a number field value as text' => [['field' => 'code', 'value' => '400'], ['code' => 'string'], ['code' => 400], true],
			'integer: numeric text equals the number' => [$code, ['code' => 'integer'], ['code' => '400'], true],
			'number: 400.0 equals 400' => [$code, ['code' => 'number'], ['code' => 400.0], true],
			'number: undeclared takes the value type' => [$code, [], ['code' => '400.0'], true],
			'number: another number differs' => [$code, ['code' => 'integer'], ['code' => 401], false],
			'number: a missing field does not match' => [$code, ['code' => 'integer'], [], false],
			'number: in a list' => [['field' => 'code', 'operator' => 'in', 'values' => [400, 404]], ['code' => 'integer'], ['code' => '404'], true],
			'boolean: true equals true' => [$flag, ['urgent' => 'boolean'], ['urgent' => true], true],
			'boolean: "true" text equals true' => [$flag, ['urgent' => 'boolean'], ['urgent' => 'true'], true],
			'boolean: "1" equals true' => [$flag, [], ['urgent' => '1'], true],
			'boolean: false differs' => [$flag, ['urgent' => 'boolean'], ['urgent' => false], false],
			'boolean: a missing field does not match true' => [$flag, ['urgent' => 'boolean'], [], false],
			'declared string wins over the value type' => [$code, ['code' => 'string'], ['code' => '400.0'], false],
			'in: values that are not a list never match' => [$inScalar, ['code' => 'integer'], ['code' => 400], false],
			'notIn: values that are not a list never match' => [$notInScalar, ['code' => 'integer'], ['code' => 401], false],
		];
	}

	/**
	 * Clause-grammar filter, declared types, created object, whether the rule fires.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, mixed>, 3: bool}>
	 */
	public static function clauseCases(): array {
		return [
			'declared string: 400.0 is not 400' => [['code' => 400], ['code' => 'string'], ['code' => '400.0'], false],
			'undeclared: 400.0 reads as the number 400' => [['code' => 400], [], ['code' => '400.0'], true],
			'declared integer: 400.0 equals "400"' => [['code' => '400'], ['code' => 'integer'], ['code' => '400.0'], true],
			'undeclared: 400.0 is not the text "400"' => [['code' => '400'], [], ['code' => '400.0'], false],
		];
	}

	#[DataProvider('clauseCases')]
	public function testCreatedClauseMapReadsTheContextTypes(array $filter, array $types, array $data, bool $fires): void {
		$matcher = new NotificationTriggerMatcher(trigger: 'created', context: ['_data' => $data, '_types' => $types]);

		$this->assertSame($fires, $matcher->matches(['type' => 'created', 'filter' => $filter]));
	}

	#[DataProvider('cases')]
	public function testCreatedClause(array $filter, array $types, array $data, bool $fires): void {
		$matcher = new NotificationTriggerMatcher(trigger: 'created', context: ['_data' => $data, '_types' => $types]);

		$this->assertSame($fires, $matcher->matches(['type' => 'created', 'filter' => $filter]));
	}

	/**
	 * Spec scenario: a `complete` rule and a `reject` rule both land the task in `completed`; each task fires only its own rule.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#scenario-two-outcomes-on-one-state-are-separately-addressable
	 */
	public function testTwoOutcomesOnOneStateAreSeparatelyAddressable(): void {
		$rules = [
			'onComplete' => ['type' => 'transition', 'action' => 'complete'],
			'onReject' => ['type' => 'transition', 'action' => 'reject'],
		];
		$fired = static function (array $context) use ($rules): array {
			$matcher = new NotificationTriggerMatcher(trigger: 'transition', context: $context);

			return array_keys(array_filter($rules, static fn (array $spec): bool => $matcher->matches(triggerSpec: $spec)));
		};

		$this->assertSame(['onComplete'], $fired(['action' => 'complete', 'from' => 'active', 'to' => 'completed']));
		$this->assertSame(['onReject'], $fired(['action' => 'reject', 'from' => 'active', 'to' => 'completed']));
	}//end testTwoOutcomesOnOneStateAreSeparatelyAddressable()
}//end class
