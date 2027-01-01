<?php

/**
 * The BRP mock seed keeps its person data in Dutch, whatever locale a user reads it in.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mock-registers/spec.md#scenario-seed-data-content-remains-in-dutch
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class MockSeedContentStaysDutchTest extends TestCase {

	/**
	 * Marianne de Jong's name, birthplace, address and municipality are the official Dutch values, in one plain string each.
	 *
	 * @return void
	 */
	public function testMarianneDeJongKeepsHerDutchRegistryValues(): void {
		$person = $this->person(slug: 'marianne-de-jong');

		$this->assertSame(expected: 'Marianne', actual: $person['voornamen']);
		$this->assertSame(expected: 'de', actual: $person['voorvoegsel']);
		$this->assertSame(expected: 'Jong', actual: $person['geslachtsnaam']);
		$this->assertSame(expected: 'Nederland', actual: $person['geboorteland']);
		$this->assertSame(expected: 'Nederlandse', actual: $person['nationaliteit']);
		$this->assertSame(expected: 'Vrijthof', actual: $person['verblijfplaats']['straat']);
		$this->assertSame(expected: 'Maastricht', actual: $person['verblijfplaats']['woonplaats']);
		$this->assertSame(expected: 'Maastricht', actual: $person['gemeenteVanInschrijving']);
	}//end testMarianneDeJongKeepsHerDutchRegistryValues()

	/**
	 * No seed person carries a translation map instead of a plain string for a name, country or municipality.
	 *
	 * @return void
	 */
	public function testNoSeedPersonHoldsATranslatedNameOrPlace(): void {
		$seed = json_decode(
			json: (string) file_get_contents(filename: __DIR__.'/../../../lib/Settings/brp_register.json'),
			associative: true
		);

		$checked = 0;
		foreach ($seed['components']['objects'] as $person) {
			foreach (['voornamen', 'geslachtsnaam', 'geboorteplaats', 'geboorteland', 'nationaliteit', 'gemeenteVanInschrijving'] as $field) {
				if (isset($person[$field]) === false) {
					continue;
				}

				$this->assertIsString(actual: $person[$field], message: $field.' of '.$person['@self']['slug'].' is not a plain string');
				$checked++;
			}
		}

		$this->assertGreaterThan(expected: 100, actual: $checked);
	}//end testNoSeedPersonHoldsATranslatedNameOrPlace()

	/**
	 * Read one seed person of the BRP register by slug.
	 *
	 * @param string $slug The person's slug
	 *
	 * @return array<string, mixed>
	 */
	private function person(string $slug): array {
		$seed = json_decode(
			json: (string) file_get_contents(filename: __DIR__.'/../../../lib/Settings/brp_register.json'),
			associative: true
		);

		foreach ($seed['components']['objects'] as $object) {
			if (($object['@self']['slug'] ?? null) === $slug) {
				return $object;
			}
		}

		$this->fail(message: 'No seed person '.$slug);
	}//end person()
}//end class
