<?php

declare(strict_types=1);

/**
 * Schema::getSchemaArray() unit tests
 *
 * A save reads the schema document several times; getSchemaArray() renders it
 * once per distinct schema content and hands out copies. These tests lock that
 * it answers exactly what the JSON round trip of getSchemaObject() answers, and
 * that no change to the schema, and no change a caller makes to its copy, is
 * ever answered from a stale document.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\SchemaDocumentMemo;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the remembered schema document.
 */
class SchemaSchemaArrayTest extends TestCase {

	/**
	 * A URL generator answering the given base URL.
	 *
	 * @param string $base The base URL.
	 *
	 * @return IURLGenerator The stub.
	 */
	private function urls(string $base = 'https://or.example'): IURLGenerator {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getBaseUrl')->willReturn($base);
		return $urls;
	}//end urls()

	/**
	 * A schema with a few properties.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setUuid('7f1c2a3e-0000-4000-8000-000000000001');
		$schema->setTitle('Zaaktype');
		$schema->setProperties(
			[
				'naam' => ['type' => 'string', 'title' => 'Naam'],
				'actief' => ['type' => 'boolean', 'default' => false],
				'adres' => ['type' => 'object', 'title' => 'Adres', 'properties' => ['straat' => ['type' => 'string']]],
			]
		);
		$schema->setRequired(['naam']);
		return $schema;
	}//end schema()

	/**
	 * The array is the JSON round trip of the schema object.
	 *
	 * @return void
	 */
	public function testItEqualsTheJsonRoundTripOfTheSchemaObject(): void {
		$schema = $this->schema();
		$urls = $this->urls();

		$expected = json_decode(json_encode($schema->getSchemaObject($urls)), associative: true);

		$this->assertSame($expected, $schema->getSchemaArray($urls));
		$this->assertSame($expected, $schema->getSchemaArray($urls));
	}//end testItEqualsTheJsonRoundTripOfTheSchemaObject()

	/**
	 * A schema with no properties gives an empty properties array, as the round trip does.
	 *
	 * @return void
	 */
	public function testAnEmptySchemaMatchesTheRoundTrip(): void {
		$schema = new Schema();
		$urls = $this->urls();

		$this->assertSame(json_decode(json_encode($schema->getSchemaObject($urls)), associative: true), $schema->getSchemaArray($urls));
	}//end testAnEmptySchemaMatchesTheRoundTrip()

	/**
	 * A changed property is answered from the new content, not the remembered one.
	 *
	 * @return void
	 */
	public function testAChangedSchemaIsRenderedAgain(): void {
		$schema = $this->schema();
		$urls = $this->urls();
		$before = $schema->getSchemaArray($urls);

		$properties = $schema->getProperties();
		$properties['nieuw'] = ['type' => 'integer'];
		$schema->setProperties($properties);
		$schema->setRequired(['naam', 'nieuw']);

		$after = $schema->getSchemaArray($urls);
		$this->assertArrayNotHasKey('nieuw', $before['properties']);
		$this->assertSame(['type' => 'integer'], $after['properties']['nieuw']);
		$this->assertSame(['naam', 'nieuw'], $after['required']);
	}//end testAChangedSchemaIsRenderedAgain()

	/**
	 * Another base URL gives another `$id`.
	 *
	 * @return void
	 */
	public function testTheBaseUrlIsPartOfTheDocument(): void {
		$schema = $this->schema();

		$first = $schema->getSchemaArray($this->urls('https://a.example'));
		$second = $schema->getSchemaArray($this->urls('https://b.example'));

		$this->assertStringStartsWith('https://a.example/', $first['$id']);
		$this->assertStringStartsWith('https://b.example/', $second['$id']);
	}//end testTheBaseUrlIsPartOfTheDocument()

	/**
	 * A caller changing its copy does not change what the next caller reads.
	 *
	 * @return void
	 */
	public function testACallerCannotChangeTheRememberedDocument(): void {
		$schema = $this->schema();
		$urls = $this->urls();

		$copy = $schema->getSchemaArray($urls);
		$copy['properties']['naam']['type'] = 'integer';
		unset($copy['required']);

		$again = $schema->getSchemaArray($urls);
		$this->assertSame('string', $again['properties']['naam']['type']);
		$this->assertSame(['naam'], $again['required']);
	}//end testACallerCannotChangeTheRememberedDocument()

	/**
	 * Two instances of the same schema content share one rendered document's values.
	 *
	 * @return void
	 */
	public function testTwoInstancesOfTheSameSchemaAnswerAlike(): void {
		$urls = $this->urls();

		$this->assertSame($this->schema()->getSchemaArray($urls), $this->schema()->getSchemaArray($urls));
	}//end testTwoInstancesOfTheSameSchemaAnswerAlike()

	/**
	 * A subclass that renders its own document is never answered from the memo.
	 *
	 * @return void
	 */
	public function testASubclassDocumentIsNotRemembered(): void {
		$urls = $this->urls();
		$plain = $this->schema();
		$plain->getSchemaArray($urls);

		$custom = new class extends Schema {
			/**
			 * A document of its own.
			 *
			 * @param IURLGenerator $urlGenerator Unused.
			 *
			 * @return \stdClass The document.
			 */
			public function getSchemaObject(IURLGenerator $urlGenerator): \stdClass {
				return (object) ['properties' => ['eigen' => ['type' => 'string']]];
			}//end getSchemaObject()
		};
		$custom->setUuid('7f1c2a3e-0000-4000-8000-000000000001');
		$custom->setTitle('Zaaktype');
		$custom->setProperties($plain->getProperties());
		$custom->setRequired(['naam']);

		$this->assertSame(['properties' => ['eigen' => ['type' => 'string']]], $custom->getSchemaArray($urls));
	}//end testASubclassDocumentIsNotRemembered()

	/**
	 * A full memo starts over: the 65th document is the only one kept, and an earlier one is rendered again.
	 *
	 * @return void
	 */
	public function testAFullMemoStartsOver(): void {
		(new SchemaDocumentMemo())->forget();
		$urls = $this->urls();

		$first = $this->schema();
		$first->setTitle('Memo 0');
		$first->getSchemaArray($urls);
		for ($i = 1; $i < 64; $i++) {
			$schema = $this->schema();
			$schema->setTitle('Memo '.$i);
			$schema->getSchemaArray($urls);
		}

		$this->assertSame(SchemaDocumentMemo::LIMIT, (new SchemaDocumentMemo())->size());

		$overflow = $this->schema();
		$overflow->setTitle('Memo 64');
		$document = $overflow->getSchemaArray($urls);

		$this->assertSame(1, (new SchemaDocumentMemo())->size());
		$this->assertSame('Memo 64', $document['title']);
		$this->assertSame('Memo 0', $first->getSchemaArray($urls)['title']);
		$this->assertSame(2, (new SchemaDocumentMemo())->size());
		(new SchemaDocumentMemo())->forget();
	}//end testAFullMemoStartsOver()
}//end class
