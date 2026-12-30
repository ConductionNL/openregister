<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of ContactMatchQuery: schema filter, property patterns, exact
 * and contained matching, and that a blank property value never matches a
 * fuzzy search (it is contained in every term).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ContactMatchQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ContactMatchQuery::class)]
final class ContactMatchQueryTest extends TestCase {

	public function testScoringAndPatternsAreCopies(): void {
		$query  = new ContactMatchQuery(searchTerm: 'Acme', matchType: 'organization');
		$scored = $query->withScoring(0.5, false);

		$this->assertSame(1.0, $query->confidence());
		$this->assertSame(0.5, $scored->confidence());
		$this->assertTrue($query->acceptsSchema(['schema' => ['title' => 'Anything']]));
		$this->assertFalse($scored->withPatterns(['name'], ['organisatie'])->acceptsSchema(['schema' => ['title' => 'Persoon']]));
		$this->assertTrue($scored->acceptsSchema(['schema' => ['title' => 'Persoon']]));
	}//end testScoringAndPatternsAreCopies()

	public function testAcceptsSchemaByTitleThenName(): void {
		$query = (new ContactMatchQuery('Acme', 'organization'))->withPatterns(['name'], ['Organisatie', 'bedrijf']);

		$this->assertTrue($query->acceptsSchema(['schema' => ['title' => 'Organisaties']]));
		$this->assertTrue($query->acceptsSchema(['schema' => ['name' => 'Bedrijfsregister']]));
		$this->assertFalse($query->acceptsSchema(['schema' => ['title' => 'Persoon', 'name' => 'organisatie']]));
		$this->assertFalse($query->acceptsSchema([]));
	}//end testAcceptsSchemaByTitleThenName()

	public function testExactMatchIgnoresCaseOnPatternKeysOnly(): void {
		$query = (new ContactMatchQuery('anna@example.org', 'email'))
			->withScoring(1.0, true)
			->withPatterns(['mail']);

		$this->assertTrue($query->matchesProperty(['eMailAdres' => 'Anna@Example.org']));
		$this->assertFalse($query->matchesProperty(['eMailAdres' => 'anna@example.org.evil']));
		$this->assertFalse($query->matchesProperty(['contact' => 'anna@example.org']));
		$this->assertFalse($query->matchesProperty(['email' => ['anna@example.org']]));
	}//end testExactMatchIgnoresCaseOnPatternKeysOnly()

	public function testFuzzyMatchContainsEitherWay(): void {
		$query = (new ContactMatchQuery('Gemeente Utrecht', 'organization'))
			->withScoring(0.5, false)
			->withPatterns(['naam']);

		$this->assertTrue($query->matchesProperty(['naam' => 'gemeente utrecht (afdeling burgerzaken)']));
		$this->assertTrue($query->matchesProperty(['handelsnaam' => 'Gemeente']));
		$this->assertFalse($query->matchesProperty(['naam' => 'Provincie Utrecht']));
	}//end testFuzzyMatchContainsEitherWay()

	public function testABlankValueNeverMatchesAFuzzySearch(): void {
		$query = (new ContactMatchQuery('Acme Holding', 'organization'))
			->withScoring(0.5, false)
			->withPatterns(['name']);

		$this->assertFalse($query->matchesProperty(['name' => '']));
		$this->assertFalse($query->matchesProperty(['name' => ' ']));
		$this->assertFalse($query->matchesProperty(['tradeName' => '   ', 'name' => '']));
		$this->assertTrue($query->matchesProperty(['tradeName' => '', 'name' => 'Acme Holding B.V.']));
	}//end testABlankValueNeverMatchesAFuzzySearch()
}//end class
