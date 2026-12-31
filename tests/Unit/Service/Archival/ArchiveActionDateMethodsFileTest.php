<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The derivation-method tables ArchiveActionDateCalculator reads from
 * archive-action-date-methods.json: the relation methods and the methods
 * refused without a source date are valid methods, the refused list is
 * `ander_datumkenmerk` plus every relation method, and every method that
 * reads a date property on the record names its config key.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator::class)]
class ArchiveActionDateMethodsFileTest extends TestCase {

	/**
	 * @param string $table The table's key in the JSON file
	 *
	 * @return array<int|string, mixed>
	 */
	private static function methods(string $table): array {
		$method = new ReflectionMethod(ArchiveActionDateCalculator::class, 'methods');
		return $method->invoke(null, $table);
	}

	public function testTheValidMethodsAreTheNineZgwDerivationMethods(): void {
		$this->assertSame(
			[
				'afgehandeld',
				'ander_datumkenmerk',
				'eigenschap',
				'gerelateerde_zaak',
				'hoofdzaak',
				'ingangsdatum_besluit',
				'termijn',
				'vervaldatum_besluit',
				'zaakobject',
			],
			self::methods('valid')
		);
	}

	public function testRefusedWithoutSourceDateIsAnderDatumkenmerkPlusEveryRelationMethod(): void {
		$this->assertSame(['ander_datumkenmerk', ...self::methods('relation')], self::methods('refusedWithoutSourceDate'));
		$this->assertNotContains('eigenschap', self::methods('refusedWithoutSourceDate'));
		$this->assertNotContains('afgehandeld', self::methods('refusedWithoutSourceDate'));
	}

	public function testEveryListedMethodIsAValidMethod(): void {
		$listed = [
			...self::methods('relation'),
			...self::methods('refusedWithoutSourceDate'),
			...array_keys(self::methods('datePropertyKeys')),
		];

		$this->assertSame([], array_values(array_diff($listed, self::methods('valid'))));
	}

	public function testEveryDatePropertyMethodNamesItsConfigKeyAndWhetherItIsRequired(): void {
		$this->assertSame(
			[
				'eigenschap'         => ['bronEigenschap', false],
				'ander_datumkenmerk' => ['sourceDateProperty', true],
				'afgehandeld'        => ['closureField', false],
				'termijn'            => ['closureField', false],
			],
			self::methods('datePropertyKeys')
		);
	}
}
