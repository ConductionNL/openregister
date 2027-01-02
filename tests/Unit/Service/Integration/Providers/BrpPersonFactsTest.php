<?php

/**
 * BrpPersonFacts reads the facts the leaf integrations need out of a BRP person record.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\BrpPersonFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BrpPersonFacts::class)]
final class BrpPersonFactsTest extends TestCase {

	private BrpPersonFacts $facts;

	protected function setUp(): void {
		parent::setUp();
		$this->facts = new BrpPersonFacts();
	}

	public function testTheCitizenServiceNumberIsTrimmedAndEmptyWhenAbsent(): void {
		$this->assertSame(expected: '123456782', actual: $this->facts->bsnOf(person: ['burgerservicenummer' => ' 123456782 ']));
		$this->assertSame(expected: '', actual: $this->facts->bsnOf(person: []));
	}

	public function testTheAddressObjectComesFromTheResidenceOrItsAddress(): void {
		$direct = ['verblijfplaats' => ['adresseerbaarObjectIdentificatie' => ' 0363010000000001 ']];
		$nested = ['verblijfplaats' => ['verblijfadres' => ['adresseerbaarObjectIdentificatie' => '0363010000000002']]];

		$this->assertSame(expected: '0363010000000001', actual: $this->facts->addressObjectOf(person: $direct));
		$this->assertSame(expected: '0363010000000002', actual: $this->facts->addressObjectOf(person: $nested));
		$this->assertSame(expected: '', actual: $this->facts->addressObjectOf(person: ['verblijfplaats' => 'onbekend']));
		$this->assertSame(expected: '', actual: $this->facts->addressObjectOf(person: []));
	}

	public function testAPersonLivesAtTheAddressObjectThatMatchesAndNeverAtAnEmptyOne(): void {
		$person = ['verblijfplaats' => ['adresseerbaarObjectIdentificatie' => '0363010000000001']];

		$this->assertTrue(condition: $this->facts->livesAt(person: $person, address: '0363010000000001'));
		$this->assertFalse(condition: $this->facts->livesAt(person: $person, address: '0363010000000002'));
		$this->assertFalse(condition: $this->facts->livesAt(person: [], address: ''));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function names(): array {
		return [
			'the full name wins' => [['naam' => ['volledigeNaam' => ' Jan de Vries ', 'voornamen' => 'Pieter']], 'Jan de Vries'],
			'built from the parts' => [['naam' => ['voornamen' => 'Jan', 'voorvoegsel' => 'de', 'geslachtsnaam' => 'Vries']], 'Jan de Vries'],
			'empty parts are skipped' => [['naam' => ['voornamen' => 'Jan', 'voorvoegsel' => '', 'geslachtsnaam' => 'Vries']], 'Jan Vries'],
			'a plain string name' => [['naam' => ' Jan Vries '], 'Jan Vries'],
			'no name' => [[], ''],
		];
	}

	/**
	 * @param array<string, mixed> $person
	 */
	#[DataProvider('names')]
	public function testTheDisplayNameIsTheFullNameOrBuiltFromItsParts(array $person, string $expected): void {
		$this->assertSame(expected: $expected, actual: $this->facts->displayName(person: $person));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: int|null}>
	 */
	public static function births(): array {
		return [
			'a plain date' => [['geboorte' => ['datum' => '1984-03-12']], 1984],
			'a partial date with a year' => [['geboorte' => ['datum' => ['jaar' => 1984, 'maand' => 3]]], 1984],
			'a year given as text' => [['geboorte' => ['datum' => ['jaar' => '1984']]], 1984],
			'a partial date with only a nested date' => [['geboorte' => ['datum' => ['datum' => '1984-03-12']]], 1984],
			'no date' => [[], null],
			'a date that is no date' => [['geboorte' => ['datum' => 'onbekend']], null],
			'a partial date without a year' => [['geboorte' => ['datum' => ['maand' => 3]]], null],
		];
	}

	/**
	 * @param array<string, mixed> $person
	 */
	#[DataProvider('births')]
	public function testTheBirthYearIsReadFromAPlainOrPartialDate(array $person, ?int $expected): void {
		$this->assertSame(expected: $expected, actual: $this->facts->birthYearOf(person: $person));
	}
}
