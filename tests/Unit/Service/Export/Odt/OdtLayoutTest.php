<?php

/**
 * Unit tests for OdtLayout: the orientation and house style an ODT is written with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Export\Odt\OdtHouseStyle;
use OCA\OpenRegister\Service\Export\Odt\OdtLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OdtLayout::class)]
#[UsesClass(OdtHouseStyle::class)]
final class OdtLayoutTest extends TestCase {

	public function testWithoutAHouseStyleTheLayoutIsPlain(): void {
		$layout = new OdtLayout(landscape: false);

		$this->assertSame([false, null], [$layout->landscape, $layout->houseStyle]);
	}

	public function testTheLayoutKeepsItsOrientationAndHouseStyle(): void {
		$style  = new OdtHouseStyle(footerLines: ['Regel']);
		$layout = new OdtLayout(landscape: true, houseStyle: $style);

		$this->assertTrue($layout->landscape);
		$this->assertSame($style, $layout->houseStyle);
	}
}//end class
