<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: NestedPathTarget (bind, numeric
 * per platform), TypedFieldsJson (serialise, pick, renamed, inserted),
 * DocxTextMatch (a match split over runs, case-insensitive, the next search
 * after the replacement) and SchemaDefaults (ensureIdentifiers, buildRequired).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Db\MagicMapper\NestedPathTarget;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults;
use OCA\OpenRegister\Db\TypedFieldsJson;
use OCA\OpenRegister\Files\Service\File\DocxTextMatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathTarget::class)]
#[CoversClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\DocxTextMatch::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class PathJsonDocxAndDefaultsObjectsTest extends TestCase {

	public function testNestedPathTargetBindsThroughTheCallable(): void {
		$target = new NestedPathTarget('t.data', static fn (string $value): string => ':p_' . $value, false);

		$this->assertSame(':p_42', $target->bind('42'));
		$this->assertSame('t.data', $target->expression);
	}//end testNestedPathTargetBindsThroughTheCallable()

	public function testNestedPathTargetNumericPerPlatform(): void {
		$bind = static fn (string $value): string => $value;

		$this->assertSame(
			"(CASE WHEN x ~ '^-?[0-9]+(\\.[0-9]+)?$' THEN CAST(x AS NUMERIC) END)",
			(new NestedPathTarget('x', $bind, true))->numeric()
		);
		$this->assertSame('CAST(x AS DECIMAL(30,10))', (new NestedPathTarget('x', $bind, false))->numeric());
	}//end testNestedPathTargetNumericPerPlatform()

	public function testTypedFieldsJsonSerialisePicksDeclaredFieldsAndFormatsDates(): void {
		$json = new TypedFieldsJson();

		$this->assertSame(
			['name' => 'Anna', 'born' => '2000-01-02T00:00:00+00:00', 'missing' => null],
			$json->serialise(
				['name' => 'string', 'born' => 'datetime', 'missing' => 'string'],
				['born' => new DateTimeImmutable('2000-01-02T00:00:00+00:00'), 'name' => 'Anna', 'extra' => 'dropped']
			)
		);
	}//end testTypedFieldsJsonSerialisePicksDeclaredFieldsAndFormatsDates()

	public function testTypedFieldsJsonRenamedKeepsOrderAndUnmappedKeys(): void {
		$this->assertSame(
			['first' => 1, 'b' => 2, 'third' => 3],
			(new TypedFieldsJson())->renamed(['a' => 1, 'b' => 2, 'c' => 3], ['a' => 'first', 'c' => 'third'])
		);
	}//end testTypedFieldsJsonRenamedKeepsOrderAndUnmappedKeys()

	public function testTypedFieldsJsonInsertedPlacesEntriesAfterTheirKey(): void {
		$this->assertSame(
			['a' => 1, 'a2' => 'x', 'a3' => 'y', 'b' => 2],
			(new TypedFieldsJson())->inserted(['a' => 1, 'b' => 2], ['a' => ['a2' => 'x', 'a3' => 'y'], 'z' => ['never' => 0]])
		);
		$this->assertSame(
			['a' => 1, 'b' => 2],
			(new TypedFieldsJson())->inserted(['a' => 1, 'b' => 2], ['b' => ['a' => 'not over a kept key']])
		);
	}//end testTypedFieldsJsonInsertedPlacesEntriesAfterTheirKey()

	/**
	 * @param string ...$texts The text of each run.
	 *
	 * @return list<DOMElement>
	 */
	private function runs(string ...$texts): array {
		$doc   = new DOMDocument();
		$nodes = [];
		foreach ($texts as $text) {
			$node = $doc->createElement('t');
			$node->textContent = $text;
			$doc->appendChild($node);
			$nodes[] = $node;
		}

		return $nodes;
	}//end runs()

	public function testDocxTextMatchReplacesAcrossRuns(): void {
		$nodes = $this->runs('Beste Jan', 'ssen, welkom');
		$match = new DocxTextMatch('JANSSEN', 'Anna');

		$this->assertTrue($match->findIn($nodes));
		$match->applyTo($nodes);

		$this->assertSame('Beste Anna', $nodes[0]->textContent);
		$this->assertSame(', welkom', $nodes[1]->textContent);
		$this->assertSame('preserve', $nodes[0]->getAttributeNS('http://www.w3.org/XML/1998/namespace', 'space'));
	}//end testDocxTextMatchReplacesAcrossRuns()

	public function testDocxTextMatchContinuesAfterTheReplacement(): void {
		$nodes = $this->runs('ab ab');
		$match = new DocxTextMatch('ab', 'abab');

		$this->assertTrue($match->findIn($nodes));
		$match->applyTo($nodes);
		$this->assertSame('abab ab', $nodes[0]->textContent);

		$this->assertTrue($match->findIn($nodes));
		$match->applyTo($nodes);
		$this->assertSame('abab abab', $nodes[0]->textContent);

		$this->assertFalse($match->findIn($nodes));
	}//end testDocxTextMatchContinuesAfterTheReplacement()

	public function testDocxTextMatchWithoutAHit(): void {
		$this->assertFalse((new DocxTextMatch('nergens', 'x'))->findIn($this->runs('tekst')));
	}//end testDocxTextMatchWithoutAHit()

	public function testEnsureIdentifiersFillsWhatIsMissing(): void {
		$schema = new Schema();
		$schema->setTitle('  Melding Openbare-Ruimte!! ');

		(new SchemaDefaults())->ensureIdentifiers($schema);

		$this->assertNotNull($schema->getUuid());
		$this->assertSame('melding-openbare-ruimte', $schema->getSlug());
		$this->assertSame('0.0.1', $schema->getVersion());
		$this->assertSame('internal', $schema->getSource());
	}//end testEnsureIdentifiersFillsWhatIsMissing()

	public function testEnsureIdentifiersKeepsWhatIsGiven(): void {
		$schema = new Schema();
		$schema->setUuid('u-1');
		$schema->setSlug('eigen');
		$schema->setVersion('2.0.0');
		$schema->setSource('https://example.org/schema.json');

		(new SchemaDefaults())->ensureIdentifiers($schema);

		$this->assertSame('u-1', $schema->getUuid());
		$this->assertSame('eigen', $schema->getSlug());
		$this->assertSame('2.0.0', $schema->getVersion());
		$this->assertSame('https://example.org/schema.json', $schema->getSource());
	}//end testEnsureIdentifiersKeepsWhatIsGiven()

	public function testBuildRequiredCollectsTrueAndTrueStrings(): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'a' => ['required' => true],
				'b' => ['required' => ' TRUE '],
				'c' => ['required' => 'yes'],
				'd' => ['required' => 1],
				'e' => [],
			]
		);

		(new SchemaDefaults())->buildRequired($schema);

		$this->assertSame(['a', 'b'], $schema->getRequired());
	}//end testBuildRequiredCollectsTrueAndTrueStrings()

	public function testBuildRequiredKeepsAnExistingList(): void {
		$schema = new Schema();
		$schema->setRequired(['z']);
		$schema->setProperties(['a' => ['required' => true]]);

		(new SchemaDefaults())->buildRequired($schema);

		$this->assertSame(['z'], $schema->getRequired());
	}//end testBuildRequiredKeepsAnExistingList()
}//end class
