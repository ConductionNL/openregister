<?php

/**
 * SchemaOrgReleaseIndex reads a Schema.org JSON-LD release into class and property indexes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\SchemaOrgReleaseIndex;
use OCA\OpenRegister\Service\SchemaImport\SchemaOrgSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaOrgReleaseIndex::class)]
#[UsesClass(SchemaOrgSnapshot::class)]
#[UsesClass(SchemaImportException::class)]
class SchemaOrgReleaseIndexTest extends TestCase {

	/**
	 * Release files written by the test, removed afterwards.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}

	private function release(string $contents): string {
		$path = tempnam(sys_get_temp_dir(), 'or-schemaorg-');
		file_put_contents($path, $contents);
		$this->files[] = $path;

		return $path;
	}

	private function index(): SchemaOrgReleaseIndex {
		return new SchemaOrgReleaseIndex(new SchemaOrgSnapshot('unused', '1.0'));
	}

	public function testClassesAndPropertiesAreIndexedByBareName(): void {
		$file = $this->release(
			json_encode(
				[
					'@graph' => [
						['@id' => 'schema:Thing', '@type' => 'rdfs:Class', 'rdfs:label' => 'Thing', 'rdfs:comment' => 'The most generic type.'],
						['@id' => 'schema:Person', '@type' => ['rdfs:Class'], 'rdfs:label' => 'Person', 'rdfs:subClassOf' => ['@id' => 'schema:Thing']],
						[
							'@id' => 'schema:name',
							'@type' => 'rdf:Property',
							'rdfs:comment' => 'The name of the item.',
							'schema:domainIncludes' => ['@id' => 'schema:Thing'],
							'schema:rangeIncludes' => [['@id' => 'schema:Text'], ['@id' => 'http://schema.org/URL'], 'ignored'],
						],
					],
				]
			)
		);

		$index = $this->index();
		$index->read($file);

		$this->assertSame(['Thing', 'Person'], array_keys($index->classes()));
		$this->assertSame(
			['iri' => 'schema:Thing', 'label' => 'Thing', 'comment' => 'The most generic type.', 'parent' => null],
			$index->classes()['Thing']
		);
		$this->assertSame('schema:Thing', $index->classes()['Person']['parent']);
		$this->assertSame('', $index->classes()['Person']['comment']);
		$this->assertSame(['Thing'], $index->properties()['name']['domains']);
		$this->assertSame(['Text', 'URL'], $index->properties()['name']['ranges']);
		$this->assertSame('name', $index->properties()['name']['label'], 'a missing label falls back to the bare name');
	}

	public function testNodesWithoutAnIdOrAKnownTypeAreLeftOutAndAReadStartsClean(): void {
		$index = $this->index();
		$index->read($this->release(json_encode(['@graph' => [['@type' => 'rdfs:Class'], ['@id' => 'schema:X', '@type' => 'schema:Other'], 'text', ['@id' => 'schema:Y']]])));

		$this->assertSame([], $index->classes());
		$this->assertSame([], $index->properties());

		$index->read($this->release(json_encode(['@graph' => [['@id' => 'schema:A', '@type' => 'rdfs:Class']]])));
		$index->read($this->release(json_encode(['@graph' => [['@id' => 'schema:B', '@type' => 'rdfs:Class']]])));

		$this->assertSame(['B'], array_keys($index->classes()), 'reading again replaces the earlier release');
	}

	public function testAMissingFileAndANonReleaseDocumentAreRefused(): void {
		try {
			$this->index()->read('/nonexistent/schemaorg.jsonld');
			$this->fail('a missing snapshot must be refused');
		} catch (SchemaImportException $e) {
			$this->assertStringContainsString('Schema.org snapshot file is missing', $e->getMessage());
		}

		$this->expectException(SchemaImportException::class);
		$this->expectExceptionMessage('not a valid JSON-LD release file');

		$this->index()->read($this->release('{"nope": []}'));
	}
}
