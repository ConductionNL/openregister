<?php

/**
 * ReferenceFilterParser::facetTarget: the referenced schema a reference facet counts over, or the refusal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\ReferenceFilterParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The parse path has its own test; this one asks for a facet's target directly.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class ReferenceFilterParserFacetTargetTest extends TestCase {
	/** @var list<string> */
	private array $resolved = [];

	private Schema $person;

	protected function setUp(): void {
		parent::setUp();
		$this->person = new Schema();
		$this->person->setSlug('person');
		$this->person->setProperties([
			'city'     => ['type' => 'string'],
			'employer' => ['type' => 'string', '$ref' => '#/components/schemas/organisation'],
		]);
	}

	private function parser(): ReferenceFilterParser {
		return new ReferenceFilterParser(function (string $reference): ?Schema {
			$this->resolved[] = $reference;
			return $reference === 'person' ? $this->person : null;
		});
	}

	private function zaak(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'applicant' => ['type' => 'string', '$ref' => '#/components/schemas/person?register=5'],
			'witnesses' => ['type' => 'array', 'items' => ['type' => 'string', 'schema' => 'person']],
			'ghost'     => ['type' => 'string', '$ref' => 'unknown'],
			'title'     => ['type' => 'string'],
			'broken'    => 'not a definition',
		]);
		return $schema;
	}

	public function testAReferenceFacetCountsOverTheReferencedSchema(): void {
		$this->assertSame($this->person, $this->parser()->facetTarget('applicant', 'city', $this->zaak()));
		$this->assertSame(['person'], $this->resolved, 'the reference is resolved by its last path segment, query string dropped');
	}

	public function testTheFieldNameIsReadTrimmed(): void {
		$this->assertSame($this->person, $this->parser()->facetTarget('applicant', ' city ', $this->zaak()));
	}

	public function testAListOfReferencesCountsOverItsItemSchema(): void {
		$this->assertSame($this->person, $this->parser()->facetTarget(' witnesses ', 'city', $this->zaak()));
	}

	public function testAFacetMayNameAReferenceFieldOfTheTarget(): void {
		$this->assertSame($this->person, $this->parser()->facetTarget('applicant', 'employer', $this->zaak()));
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function refusals(): array {
		$at = '_facets[_ref][%s]';
		return [
			'a suffix'                 => ['applicant:1', 'city', sprintf($at, 'applicant:1').': a facet names the property without a suffix.'],
			'no such property'         => ['nobody', 'city', sprintf($at, 'nobody').": the schema has no property 'nobody'."],
			'property not a definition' => ['broken', 'city', sprintf($at, 'broken').": the schema has no property 'broken'."],
			'not a reference'          => ['title', 'city', sprintf($at, 'title').": the property 'title' is not a reference to another schema."],
			'target not found'         => ['ghost', 'city', sprintf($at, 'ghost').": the schema 'unknown' that property 'ghost' references cannot be found."],
			'no such field'            => ['applicant', 'age', sprintf($at, 'applicant').": the referenced schema has no field 'age'."],
			'a chained field'          => ['applicant', 'employer.name', sprintf($at, 'applicant').' (employer.name) reaches through more than one reference'],
			'a chained property'       => ['applicant.employer', 'city', '_ref[applicant.employer] (applicant.employer) reaches through more than one reference'],
			'an empty property'        => ['  ', 'city', '_ref[  ] names no property.'],
		];
	}

	#[DataProvider('refusals')]
	public function testAFacetThatCannotBeCountedIsRefused(string $property, string $field, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$this->parser()->facetTarget($property, $field, $this->zaak());
	}
}
