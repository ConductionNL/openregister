<?php

/**
 * NullFilter::conditionsFor() called directly: orNull, inOrEmpty and both together.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-list-filter-can-match-a-value-or-no-value-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\Db\MagicMapper\NullFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Before, only the magic-table goldens reached the inOrEmpty half of conditionsFor().
 */
class NullFilterConditionsForTest extends TestCase {
	private const EMPTY_CHAR = "t.c IS NULL OR CAST(t.c AS CHAR) IN ('', '[]')";

	private const EMPTY_TEXT = "t.c IS NULL OR CAST(t.c AS TEXT) IN ('', '[]')";

	/**
	 * A path builder: a list is one IN, a bag one condition per operator, a scalar an equality.
	 *
	 * @return callable
	 */
	private static function builder(): callable {
		return static function (mixed $criterion): array {
			if (is_array($criterion) === false) {
				return ["t.c = '" . $criterion . "'"];
			}

			if (array_is_list($criterion) === true) {
				return ['t.c IN (' . implode(',', $criterion) . ')'];
			}

			return array_map(static fn (string $op): string => 't.c ' . $op . ' ' . json_encode($criterion[$op]), array_keys($criterion));
		};
	}

	/**
	 * @return array<string, array{mixed, list<string>}>
	 */
	public static function criteria(): array {
		return [
			'a plain value' => ['open', ["t.c = 'open'"]],
			'orNull alone adds nothing' => [['orNull' => true], []],
			'orNull widens the bag' => [['ne' => 'x', 'orNull' => true], ['((t.c ne "x") OR t.c IS NULL)']],
			'inOrEmpty: one of the values or no value' => [['inOrEmpty' => ['a', 'b']], ['((t.c IN (a,b)) OR ' . self::EMPTY_CHAR . ')']],
			'inOrEmpty ANDs with another operator' => [
				['inOrEmpty' => ['a'], 'ne' => 'x'],
				['t.c ne "x"', '((t.c IN (a)) OR ' . self::EMPTY_CHAR . ')'],
			],
			'orNull widens the other operators, not inOrEmpty' => [
				['inOrEmpty' => ['a'], 'ne' => 'x', 'orNull' => true],
				['((t.c ne "x") OR t.c IS NULL)', '((t.c IN (a)) OR ' . self::EMPTY_CHAR . ')'],
			],
			'inOrEmpty with only blanks is no value' => [['inOrEmpty' => ['', null]], ['(' . self::EMPTY_CHAR . ')']],
		];
	}

	#[DataProvider('criteria')]
	public function testConditionsFor(mixed $criterion, array $expected): void {
		$this->assertSame($expected, NullFilter::conditionsFor(criterion: $criterion, column: 't.c', build: self::builder()));
	}

	public function testOnPostgresqlTheEmptyTestCastsToText(): void {
		$this->assertSame(
			['((t.c IN (a)) OR ' . self::EMPTY_TEXT . ')'],
			NullFilter::conditionsFor(criterion: ['inOrEmpty' => ['a']], column: 't.c', build: self::builder(), postgres: static fn (): bool => true)
		);
		$this->assertSame(
			['((t.c IN (a)) OR ' . self::EMPTY_CHAR . ')'],
			NullFilter::conditionsFor(criterion: ['inOrEmpty' => ['a']], column: 't.c', build: self::builder(), postgres: static fn (): bool => false)
		);
	}

	public function testThePlatformIsAskedOnlyForInOrEmpty(): void {
		$asked = 0;
		$postgres = static function () use (&$asked): bool {
			$asked++;
			return true;
		};

		NullFilter::conditionsFor(criterion: ['ne' => 'x', 'orNull' => true], column: 't.c', build: self::builder(), postgres: $postgres);
		$this->assertSame(0, $asked);

		NullFilter::conditionsFor(criterion: ['inOrEmpty' => ['a']], column: 't.c', build: self::builder(), postgres: $postgres);
		$this->assertSame(1, $asked);
	}

	public function testValuesTheBuilderTurnsIntoNothingLeaveOnlyNoValue(): void {
		$this->assertSame(
			['(' . self::EMPTY_CHAR . ')'],
			NullFilter::conditionsFor(criterion: ['inOrEmpty' => ['a']], column: 't.c', build: static fn (mixed $c): array => [])
		);
	}
}
