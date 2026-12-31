<?php

/**
 * MatrixRowValuesTest — the values one department matrix row applies to.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\MatrixRowValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\MatrixRowValues::class)]
class MatrixRowValuesTest extends TestCase {

	public function testValueIsPreferredOverValues(): void {
		$this->assertSame(['sales'], (new MatrixRowValues())->valuesOf(row: ['value' => 'sales', 'values' => ['hr']], ownValues: []));
	}//end testValueIsPreferredOverValues()

	public function testValuesListIsTrimmedWithoutBlanksOrRepeats(): void {
		$row = ['values' => [' hr ', '', 'hr', 'it', '  ', 7]];

		$this->assertSame(['hr', 'it', '7'], (new MatrixRowValues())->valuesOf(row: $row, ownValues: []));
	}//end testValuesListIsTrimmedWithoutBlanksOrRepeats()

	public function testSelfIsReplacedByTheCallersOwnValues(): void {
		$row = ['values' => ['hr', '$self']];

		$this->assertSame(['hr', 'sales'], (new MatrixRowValues())->valuesOf(row: $row, ownValues: ['hr', 'sales']));
	}//end testSelfIsReplacedByTheCallersOwnValues()

	public function testSelfWithoutOwnValuesAppliesToNothing(): void {
		$this->assertSame([], (new MatrixRowValues())->valuesOf(row: ['value' => '$self'], ownValues: []));
	}//end testSelfWithoutOwnValuesAppliesToNothing()

	public function testUnreadableOrAbsentValuesApplyToNothing(): void {
		$values = new MatrixRowValues();

		$this->assertSame([], $values->valuesOf(row: [], ownValues: ['hr']));
		$this->assertSame([], $values->valuesOf(row: ['value' => 12], ownValues: ['hr']));
	}//end testUnreadableOrAbsentValuesApplyToNothing()
}//end class
