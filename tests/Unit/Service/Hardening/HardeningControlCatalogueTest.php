<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Hardening\HardeningControlCatalogue;
use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every declared control answers its own baseline and comparator, and an
 * undeclared one answers the closed defaults.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md
 */
#[CoversClass(HardeningControlCatalogue::class)]
final class HardeningControlCatalogueTest extends TestCase {

	public function testEveryAdministeredControlAnswersItsDeclaration(): void {
		$catalogue = new HardeningControlCatalogue();
		foreach (HardeningPolicy::CONTROLS as $control => [, $baseline, $comparator]) {
			$this->assertTrue($catalogue->isKnown(control: $control), $control);
			$this->assertSame($baseline, $catalogue->baseline(control: $control), $control);
			$this->assertSame($comparator, $catalogue->comparator(control: $control), $control);
		}
	}//end testEveryAdministeredControlAnswersItsDeclaration()

	public function testEveryReportedControlAnswersItsDeclaration(): void {
		$catalogue = new HardeningControlCatalogue();
		foreach (HardeningPolicy::REPORTED_CONTROLS as $control => [$baseline, $comparator]) {
			$this->assertTrue($catalogue->isKnown(control: $control), $control);
			$this->assertSame($baseline, $catalogue->baseline(control: $control), $control);
			$this->assertSame($comparator, $catalogue->comparator(control: $control), $control);
		}
	}//end testEveryReportedControlAnswersItsDeclaration()

	public function testAnUndeclaredControlAnswersTheDefaults(): void {
		$catalogue = new HardeningControlCatalogue();

		$this->assertFalse($catalogue->isKnown(control: 'invented.control'));
		$this->assertSame(0, $catalogue->baseline(control: 'invented.control'));
		$this->assertSame('atLeast', $catalogue->comparator(control: 'invented.control'));
	}//end testAnUndeclaredControlAnswersTheDefaults()
}//end class
