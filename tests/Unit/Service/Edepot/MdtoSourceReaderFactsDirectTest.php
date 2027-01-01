<?php

/**
 * MdtoSourceReader's core facts, aggregatieniveau and parties, and
 * MdtoDocumentWriter's identificatie, each called by name: the retention
 * block's spellings win over TMLO's, a disposal category without a source
 * list names the fallback list, a non-date archiefactiedatum is dropped, and
 * a party without a name is skipped.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-generated-mdto-documents-must-validate-against-the-vendored-mdto-xml-1-0-1-xsd
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\ObjectArchivalAnnotation;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoSourceReader;
use OCA\OpenRegister\Service\Edepot\MdtoValueReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Edepot\MdtoSourceReader::class)]
#[CoversClass(\OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\MdtoValueReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\ArchivalFactKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\Edepot\ArchivalSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MdtoSourceReaderFactsDirectTest extends TestCase {

	/**
	 * The reader, with the given schema annotation for every object.
	 *
	 * @param array<string, mixed> $annotation The evaluated annotation.
	 *
	 * @return MdtoSourceReader The reader.
	 */
	private function reader(array $annotation = []): MdtoSourceReader {
		$annotations = $this->createMock(ObjectArchivalAnnotation::class);
		$annotations->method('forObject')->willReturn($annotation);
		return new MdtoSourceReader(values: new MdtoValueReader(), annotations: $annotations);
	}//end reader()

	/**
	 * An object with the given retention and TMLO blocks.
	 *
	 * @param array<string, mixed>|null $retention The retention block.
	 * @param array<string, mixed>|null $tmlo      The TMLO block.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(?array $retention = null, ?array $tmlo = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		if ($retention !== null) {
			$object->setRetention($retention);
		}

		if ($tmlo !== null) {
			$object->setTmlo($tmlo);
		}

		return $object;
	}//end object()

	/**
	 * The retention block's facts are read under its own keys, and its source list names the category's list.
	 *
	 * @return void
	 */
	public function testCoreFactsFromTheRetentionBlock(): void {
		$object = self::object(
			retention: [
				'archiefnominatie'   => 'vernietigen',
				'bewaartermijn'      => 'P10Y',
				'archiefactiedatum'  => '2036-01-01',
				'classification'     => '1.1',
				'selectielijstBron'  => 'Selectielijst gemeenten 2020',
				'toelichting'        => 'Afgehandeld',
			],
			tmlo: ['classification' => 'BAG-01', 'archiefnominatie' => 'bewaren']
		);

		$this->assertSame(
			[
				'appraisal'        => 'vernietigen',
				'retentionPeriod'  => 'P10Y',
				'disposalDate'     => '2036-01-01',
				'disposalCategory' => ['label' => '1.1', 'list' => 'Selectielijst gemeenten 2020'],
				'classification'   => 'BAG-01',
				'description'      => 'Afgehandeld',
			],
			$this->reader()->coreFacts(object: $object)
		);
	}//end testCoreFactsFromTheRetentionBlock()

	/**
	 * TMLO's spellings are read when the retention block has none; no source list gives the fallback list; a non-date is dropped.
	 *
	 * @return void
	 */
	public function testCoreFactsFromTmloSpellings(): void {
		$object = self::object(
			tmlo: [
				'archiefnominatie'       => 'bewaren',
				'bewaarTermijn'          => 'P20Y',
				'archiefactiedatum'      => '2036-01-01T10:00:00Z',
				'vernietigingsCategorie' => '11.1',
				'toelichting'            => '',
			]
		);

		$facts = $this->reader()->coreFacts(object: $object);

		$this->assertSame('bewaren', $facts['appraisal']);
		$this->assertSame('P20Y', $facts['retentionPeriod']);
		$this->assertNull($facts['disposalDate'], 'a timestamp is not an xsd:date');
		$this->assertSame(['label' => '11.1', 'list' => MdtoSourceReader::CATEGORY_LIST_FALLBACK], $facts['disposalCategory']);
		$this->assertNull($facts['classification']);
		$this->assertNull($facts['description'], 'an empty text is no description');
	}//end testCoreFactsFromTmloSpellings()

	/**
	 * An object that says nothing about its archiving has no facts, not empty ones.
	 *
	 * @return void
	 */
	public function testCoreFactsOfABareObjectAreAllNull(): void {
		$facts = $this->reader()->coreFacts(object: self::object());

		$this->assertSame(
			['appraisal', 'retentionPeriod', 'disposalDate', 'disposalCategory', 'classification', 'description'],
			array_keys($facts)
		);
		$this->assertSame([null, null, null, null, null, null], array_values($facts));
	}//end testCoreFactsOfABareObjectAreAllNull()

	/**
	 * A declared aggregatieniveau keeps its label and code; a plain TMLO term has no code; none is null.
	 *
	 * @return void
	 */
	public function testAggregationLevelFromItsDeclaredSources(): void {
		$reader = $this->reader();

		$this->assertSame(
			['label' => 'Dossier', 'code' => 'D'],
			$reader->aggregationLevel(object: self::object(retention: ['aggregationLevel' => ['label' => 'Dossier', 'code' => 'D']]))
		);
		$this->assertSame(
			['label' => 'Archiefstuk', 'code' => null],
			$reader->aggregationLevel(object: self::object(tmlo: ['aggregatieniveau' => 'Archiefstuk']))
		);
		$this->assertSame(
			['label' => 'Serie', 'code' => null],
			$this->reader(annotation: ['aggregationLevel' => 'Serie'])->aggregationLevel(object: self::object())
		);
		$this->assertNull($reader->aggregationLevel(object: self::object()));
	}//end testAggregationLevelFromItsDeclaredSources()

	/**
	 * The object's own retention block wins over the level its schema declares.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#scenario-the-object-overrides-its-schema
	 *
	 * @return void
	 */
	public function testTheObjectsOwnLevelOverridesTheSchemas(): void {
		$reader = $this->reader(annotation: ['aggregationLevel' => 'Dossier']);

		$this->assertSame(
			['label' => 'Archiefstuk', 'code' => null],
			$reader->aggregationLevel(object: self::object(retention: ['aggregationLevel' => 'Archiefstuk']))
		);
		$this->assertSame(['label' => 'Dossier', 'code' => null], $reader->aggregationLevel(object: self::object()), 'without its own level the schema\'s applies');
	}//end testTheObjectsOwnLevelOverridesTheSchemas()

	/**
	 * The annotation's parties come back with role, name and id; a party without a name is skipped.
	 *
	 * @return void
	 */
	public function testPartiesFromTheAnnotation(): void {
		$reader = $this->reader(
			annotation: [
				'parties' => [
					['role' => 'Aanvrager', 'name' => 'J. Jansen', 'id' => 123],
					['name' => 'Gemeente Zuiddrecht'],
					['role' => 'Behandelaar', 'name' => ''],
					['role' => 'Behandelaar'],
					'loose',
				],
			]
		);

		$this->assertSame(
			[
				['role' => 'Aanvrager', 'name' => 'J. Jansen', 'id' => '123'],
				['role' => '', 'name' => 'Gemeente Zuiddrecht', 'id' => null],
			],
			$reader->parties(object: self::object())
		);
		$this->assertSame([], $this->reader()->parties(object: self::object()));
		$this->assertSame([], $this->reader(annotation: ['parties' => 'J. Jansen'])->parties(object: self::object()));
	}//end testPartiesFromTheAnnotation()

	/**
	 * identificatie writes its kenmerk and bron, in that order, under one element in the MDTO namespace.
	 *
	 * @return void
	 */
	public function testIdentificatieWritesKenmerkThenBron(): void {
		$writer          = new MdtoDocumentWriter();
		[$dom, $content] = $writer->createDocument(kind: 'informatieobject');

		$writer->identificatie(parent: $content, name: 'identificatie', kenmerk: 'ZAAK-2026-0001', bron: 'Zaaksysteem');

		$this->assertSame(1, $content->childNodes->length);
		$element = $content->firstChild;
		$this->assertSame('identificatie', $element->localName);
		$this->assertSame(MdtoDocumentWriter::MDTO_NAMESPACE, $element->namespaceURI);
		$children = [];
		foreach ($element->childNodes as $child) {
			$children[] = [$child->localName, $child->textContent];
		}

		$this->assertSame([['identificatieKenmerk', 'ZAAK-2026-0001'], ['identificatieBron', 'Zaaksysteem']], $children);
		$this->assertStringContainsString('<mdto:identificatieKenmerk>ZAAK-2026-0001</mdto:identificatieKenmerk>', $writer->serialise(dom: $dom));
	}//end testIdentificatieWritesKenmerkThenBron()
}//end class
