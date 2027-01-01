<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of SchemaOrgSnapshot over a small JSON-LD release: bare names
 * from every IRI spelling, class IRIs, ancestry (stops at unknown parents),
 * properties with ancestors (the nearest class wins a shared name), domain and
 * range lists (single or many), class search, and the two refusals.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\SchemaOrgSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\SchemaOrgSnapshot::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SchemaImportException::class)]
final class SchemaOrgSnapshotTest extends TestCase {

	/**
	 * The release fixture on disk.
	 *
	 * @var string
	 */
	private string $file = '';

	protected function setUp(): void {
		$this->file = (string)tempnam(sys_get_temp_dir(), 'schemaorg');
		file_put_contents($this->file, json_encode(['@graph' => [
			['@id' => 'schema:Thing', '@type' => 'rdfs:Class', 'rdfs:label' => 'Thing', 'rdfs:comment' => 'The most generic type.'],
			[
				'@id' => 'schema:Organization',
				'@type' => ['rdfs:Class'],
				'rdfs:subClassOf' => ['@id' => 'schema:Thing'],
				'rdfs:comment' => 'An organization such as a school.',
			],
			['@id' => 'https://schema.org/LocalBusiness', '@type' => 'rdfs:Class', 'rdfs:subClassOf' => ['@id' => 'http://schema.org/Organization']],
			['@id' => 'schema:Orphan', '@type' => 'rdfs:Class', 'rdfs:subClassOf' => ['@id' => 'schema:Missing']],
			[
				'@id' => 'schema:name',
				'@type' => 'rdf:Property',
				'rdfs:comment' => 'The name of the item.',
				'schema:domainIncludes' => ['@id' => 'schema:Thing'],
				'schema:rangeIncludes' => ['@id' => 'schema:Text'],
			],
			[
				'@id' => 'schema:legalName',
				'@type' => 'rdf:Property',
				'schema:domainIncludes' => [['@id' => 'schema:Organization'], 'junk', ['label' => 'no id'], ['@id' => 'schema:Person']],
			],
			['@id' => 'schema:priceRange', '@type' => 'rdf:Property', 'schema:domainIncludes' => ['@id' => 'schema:LocalBusiness']],
			['@id' => 'schema:alias', '@type' => 'rdf:Property', 'rdfs:label' => 'nearest', 'schema:domainIncludes' => ['@id' => 'schema:Organization']],
			['@id' => 'schema:alias2', '@type' => 'rdf:Property'],
			['@id' => 'schema:Ignored', '@type' => 'schema:DataType', 'schema:domainIncludes' => ['@id' => 'schema:Organization']],
			['@type' => 'rdfs:Class'],
			'not a node',
		]]));
	}//end setUp()

	protected function tearDown(): void {
		@unlink($this->file);
	}//end tearDown()

	private function snapshot(): SchemaOrgSnapshot {
		return new SchemaOrgSnapshot($this->file, '29.1');
	}//end snapshot()

	public function testBareNamesAndIris(): void {
		$snapshot = $this->snapshot();
		$this->assertSame('29.1', $snapshot->version());
		foreach (['https://schema.org/Person', 'http://schema.org/Person', 'schema:Person', ' Person ', 'Person'] as $reference) {
			$this->assertSame('Person', $snapshot->bareName($reference), $reference);
		}

		$this->assertSame('ex:Person', $snapshot->bareName('ex:Person'));
		$this->assertSame('https://schema.org/Person', $snapshot->classIri('Person'));
	}//end testBareNamesAndIris()

	public function testClassesAreIndexedWithLabelCommentAndParent(): void {
		$snapshot = $this->snapshot();
		$this->assertSame(
			['iri' => 'https://schema.org/LocalBusiness', 'label' => 'LocalBusiness', 'comment' => '', 'parent' => 'http://schema.org/Organization'],
			$snapshot->findClass('LocalBusiness')
		);
		$this->assertSame('The most generic type.', $snapshot->findClass('https://schema.org/Thing')['comment']);
		$this->assertNull($snapshot->findClass('Thing')['parent']);
		$this->assertNull($snapshot->findClass('Ignored'));
		$this->assertNull($snapshot->findClass('name'));
	}//end testClassesAreIndexedWithLabelCommentAndParent()

	public function testAncestryWalksUpAndStopsAtAnUnknownParent(): void {
		$snapshot = $this->snapshot();
		$this->assertSame(['LocalBusiness', 'Organization', 'Thing'], $snapshot->ancestryOf('LocalBusiness'));
		$this->assertSame(['Orphan'], $snapshot->ancestryOf('Orphan'));
		$this->assertSame([], $snapshot->ancestryOf('Nope'));
	}//end testAncestryWalksUpAndStopsAtAnUnknownParent()

	public function testPropertiesCarryDomainAndRangeLists(): void {
		$direct = $this->snapshot()->directPropertiesOf('Organization');
		$this->assertSame(['legalName', 'alias'], array_keys($direct));
		$this->assertSame(['Organization', 'Person'], $direct['legalName']['domains']);
		$this->assertSame([], $direct['legalName']['ranges']);
		$this->assertSame('legalName', $direct['legalName']['label']);

		$name = $this->snapshot()->directPropertiesOf('Thing')['name'];
		$this->assertSame(
			['iri' => 'schema:name', 'label' => 'name', 'comment' => 'The name of the item.', 'domains' => ['Thing'], 'ranges' => ['Text']],
			$name
		);
	}//end testPropertiesCarryDomainAndRangeLists()

	public function testPropertiesWithAncestorsKeepTheNearestClassFirst(): void {
		$all = $this->snapshot()->propertiesWithAncestors('LocalBusiness');
		$this->assertSame(['priceRange', 'legalName', 'alias', 'name'], array_keys($all));
		$this->assertSame('nearest', $all['alias']['label']);
		$this->assertSame([], $this->snapshot()->propertiesWithAncestors('Nope'));
	}//end testPropertiesWithAncestorsKeepTheNearestClassFirst()

	public function testSearchMatchesNameOrCommentUpToTheLimit(): void {
		$snapshot = $this->snapshot();
		$this->assertSame(['Organization'], array_column($snapshot->searchClasses(' SCHOOL '), 'label'));
		$this->assertSame(['Organization'], array_column($snapshot->searchClasses('organ'), 'label'));
		$this->assertSame(['LocalBusiness'], array_column($snapshot->searchClasses('business'), 'label'));
		$this->assertCount(4, $snapshot->searchClasses(''));
		$this->assertSame(['Thing', 'Organization'], array_column($snapshot->searchClasses('', 2), 'label'));
		$this->assertSame(['LocalBusiness'], array_column($snapshot->searchClasses('localbusiness', 1), 'label'));
		$this->assertSame([], $snapshot->searchClasses('zzz'));
	}//end testSearchMatchesNameOrCommentUpToTheLimit()

	public function testAMissingOrMalformedReleaseIsRefused(): void {
		try {
			(new SchemaOrgSnapshot($this->file.'-gone', '1'))->findClass('Thing');
			$this->fail('Expected a refusal.');
		} catch (SchemaImportException $e) {
			$this->assertSame('Schema.org snapshot file is missing: '.$this->file.'-gone', $e->getMessage());
		}

		file_put_contents($this->file, json_encode(['graph' => []]));
		$this->expectException(SchemaImportException::class);
		$this->expectExceptionMessage('Schema.org snapshot is not a valid JSON-LD release file.');
		$this->snapshot()->searchClasses('x');
	}//end testAMissingOrMalformedReleaseIsRefused()
}//end class
