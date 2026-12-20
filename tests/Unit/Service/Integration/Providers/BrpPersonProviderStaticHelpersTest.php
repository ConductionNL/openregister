<?php

/**
 * Characterisation tests for the static helpers BrpPersonProvider's family answer is built from.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\BrpPersonFacts;
use OCA\OpenRegister\Service\Integration\Providers\BrpPersonProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The birth year, address and relative filters of BrpPersonProvider, read through reflection.
 */
class BrpPersonProviderStaticHelpersTest extends TestCase {

	/**
	 * Call a private static helper.
	 *
	 * @param string              $method The helper.
	 * @param array<string,mixed> $args   Its named arguments.
	 *
	 * @return mixed
	 */
	private static function call(string $method, array $args): mixed {
		return (new ReflectionMethod(BrpPersonProvider::class, $method))->invoke(null, ...$args);
	}//end call()

	/**
	 * The birth year comes from `jaar`, a nested `datum` string or a plain date string.
	 *
	 * @return void
	 */
	public function testBirthYearOfEveryDateShape(): void {
		$cases = [
			[['geboorte' => ['datum' => ['type' => 'JaarDatum', 'jaar' => 2012]]], 2012],
			[['geboorte' => ['datum' => ['jaar' => '1999']]], 1999],
			[['geboorte' => ['datum' => ['jaar' => 'x', 'datum' => '1980-05-01']]], 1980],
			[['geboorte' => ['datum' => ['type' => 'Datum', 'datum' => '2001-02-03']]], 2001],
			[['geboorte' => ['datum' => '1975-12-31']], 1975],
			[['geboorte' => ['datum' => 'unknown']], null],
			[['geboorte' => ['datum' => ['type' => 'DatumOnbekend']]], null],
			[['geboorte' => ['datum' => 1975]], null],
			[[], null],
		];
		foreach ($cases as [$person, $year]) {
			self::assertSame($year, (new BrpPersonFacts())->birthYearOf(person: $person));
		}
	}//end testBirthYearOfEveryDateShape()

	/**
	 * Only asked, living relatives remain, in answer order.
	 *
	 * @return void
	 */
	public function testLivingRelativesKeepsAskedLivingOnes(): void {
		$relatives = [
			['burgerservicenummer' => '1'],
			['burgerservicenummer' => ' 2 ', 'overlijden' => ['datum' => '2020-01-01']],
			['burgerservicenummer' => '3'],
			['burgerservicenummer' => ' 4 '],
			[],
		];
		$kept = self::call('livingRelatives', ['relatives' => $relatives, 'relationOf' => ['2' => 'child', '4' => 'partner', '1' => 'child']]);

		self::assertSame([['burgerservicenummer' => '1'], ['burgerservicenummer' => ' 4 ']], $kept);
	}//end testLivingRelativesKeepsAskedLivingOnes()

	/**
	 * A person lives at an address only when that address is known and equal.
	 *
	 * @return void
	 */
	public function testLivesAt(): void {
		$person = ['verblijfplaats' => ['verblijfadres' => ['adresseerbaarObjectIdentificatie' => ' 0363 ']]];

		self::assertTrue((new BrpPersonFacts())->livesAt(person: $person, address: '0363'));
		self::assertFalse((new BrpPersonFacts())->livesAt(person: $person, address: '0599'));
		self::assertFalse((new BrpPersonFacts())->livesAt(person: [], address: ''));
	}//end testLivesAt()
}//end class
