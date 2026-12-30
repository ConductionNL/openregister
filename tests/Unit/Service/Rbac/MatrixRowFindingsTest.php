<?php

/**
 * MatrixRowFindings: what is wrong with one row of a department/role matrix.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\MatrixRowFindings;
use OCA\OpenRegister\Service\Rbac\MatrixRowRun;
use OCA\OpenRegister\Service\Rbac\MatrixShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\MatrixRowFindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\MatrixRowRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\MatrixShape::class)]
class MatrixRowFindingsTest extends TestCase {

	/**
	 * The run of row 3 on a schema with `department` and `status`, keyed on `department`.
	 *
	 * @return MatrixRowRun The run.
	 */
	private static function rowThree(): MatrixRowRun {
		return new MatrixRowRun(
			name: 'Row 3',
			shape: new MatrixShape(properties: ['department' => [], 'status' => []], field: 'department')
		);
	}//end rowThree()

	/**
	 * The codes of a list of findings, in order.
	 *
	 * @param array<int, array{code: string, message: string}> $findings The findings.
	 *
	 * @return array<int, string> The codes.
	 */
	private static function codes(array $findings): array {
		return array_column($findings, 'code');
	}//end codes()

	/**
	 * A row with a group, a known action, a date and a condition on a property reads.
	 *
	 * @return void
	 */
	public function testAWellFormedRowHasNoFindings(): void {
		$row = ['group' => 'hr', 'actions' => ['read', 'update'], 'until' => '2027-01-01', 'where' => ['status' => 'open']];

		$this->assertSame([], (new MatrixRowFindings())->findings($row, self::rowThree()));
	}//end testAWellFormedRowHasNoFindings()

	/**
	 * A row that is not an object gets one finding naming the row, and no `where` checks.
	 *
	 * @return void
	 */
	public function testARowThatIsNotAnObjectIsNamed(): void {
		$findings = (new MatrixRowFindings())->findings('hr', self::rowThree());

		$this->assertSame([['code' => 'matrix.bad-row', 'message' => 'Row 3 is not an object.']], $findings);
	}//end testARowThatIsNotAnObjectIsNamed()

	/**
	 * A row without a group and without actions gets both findings, each naming the row.
	 *
	 * @return void
	 */
	public function testARowWithoutGroupOrActionsGetsBothFindings(): void {
		$findings = (new MatrixRowFindings())->findings(['group' => '  ', 'actions' => []], self::rowThree());

		$this->assertSame(
			[
				['code' => 'matrix.no-group', 'message' => 'Row 3 names no role group.'],
				['code' => 'matrix.no-actions', 'message' => 'Row 3 grants no action.'],
			],
			$findings
		);
	}//end testARowWithoutGroupOrActionsGetsBothFindings()

	/**
	 * An action the engine does not resolve is refused, unless the schema declares it.
	 *
	 * @return void
	 */
	public function testAnUnknownActionIsRefusedUnlessTheSchemaDeclaresIt(): void {
		$row = ['group' => 'hr', 'actions' => ['read', ' approve ']];

		$this->assertSame(
			[
				[
					'code' => 'matrix.unknown-action',
					'message' => 'Row 3 names the action "approve", which is not one this engine resolves.',
				],
			],
			(new MatrixRowFindings())->findings($row, self::rowThree())
		);
		$this->assertSame([], (new MatrixRowFindings(declaredActions: ['approve']))->findings($row, self::rowThree()));
	}//end testAnUnknownActionIsRefusedUnlessTheSchemaDeclaresIt()

	/**
	 * An `until` that is not a date is refused.
	 *
	 * @return void
	 */
	public function testAnUntilThatIsNotADateIsRefused(): void {
		$checks = new MatrixRowFindings();

		$row    = ['group' => 'hr', 'actions' => ['read']];

		$this->assertSame(['matrix.bad-until'], self::codes($checks->findings([...$row, 'until' => 'someday'], self::rowThree())));
		$this->assertSame(['matrix.bad-until'], self::codes($checks->findings([...$row, 'until' => 20270101], self::rowThree())));
	}//end testAnUntilThatIsNotADateIsRefused()

	/**
	 * A `where` that is a list, not an object, gets one finding and its entries are not read.
	 *
	 * @return void
	 */
	public function testAWhereThatIsAListIsRefused(): void {
		$findings = (new MatrixRowFindings())->findings(['group' => 'hr', 'actions' => ['read'], 'where' => ['status']], self::rowThree());

		$this->assertSame([['code' => 'matrix.bad-where', 'message' => 'Row 3: where must be an object.']], $findings);
	}//end testAWhereThatIsAListIsRefused()

	/**
	 * A `where` key that repeats the matrix field or names no property is refused, key before value.
	 *
	 * @return void
	 */
	public function testAWhereKeyMustBeAnotherPropertyOrMetadata(): void {
		$row = [
			'group' => 'hr',
			'actions' => ['read'],
			'where' => ['department' => 'x', 'afdeling' => ['$nope' => 1], '_owner' => 'admin'],
		];

		$this->assertSame(
			[
				[
					'code' => 'matrix.where-repeats-field',
					'message' => 'Row 3: where repeats the matrix field "department".',
				],
				[
					'code' => 'matrix.where-unknown-field',
					'message' => 'Row 3: where names "afdeling", which is neither a property of this schema nor _organisation or _owner.',
				],
			],
			(new MatrixRowFindings())->findings($row, self::rowThree())
		);
	}//end testAWhereKeyMustBeAnotherPropertyOrMetadata()

	/**
	 * A `where` value that is not a value, a non-empty list or {$in: [...]} is refused.
	 *
	 * @return void
	 */
	public function testAWhereValueMustReadAsACondition(): void {
		$findings = (new MatrixRowFindings())->findings(['group' => 'hr', 'actions' => ['read'], 'where' => ['status' => []]], self::rowThree());

		$this->assertSame(
			[
				[
					'code' => 'matrix.bad-where-value',
					'message' => 'Row 3: the condition on "status" must be a value, a non-empty list of values or {$in: [...]}.',
				],
			],
			$findings
		);
	}//end testAWhereValueMustReadAsACondition()
}//end class
