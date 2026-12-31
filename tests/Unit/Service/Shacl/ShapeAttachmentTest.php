<?php

/**
 * ShapeAttachmentTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\Shacl\ShapeAttachment;
use OCA\OpenRegister\Service\Shacl\ShapesDocument;
use OCA\OpenRegister\Service\Shacl\ShapeSlicer;
use OCA\OpenRegister\Service\Shacl\ShapeSlicing;
use OCA\OpenRegister\Service\Shacl\ShapesParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A shapes document is attached to a schema as a slice with provenance,
 * through the schema update path (shacl-validation REQ-SHV-001).
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShapeAttachment::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\SchemaClassIri::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShapesDocument::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShapeSlicing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Shacl\ShapeTriples::class)]
#[UsesClass(\OCA\OpenRegister\Service\Shacl\ShapesParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Shacl\ShapeSlicer::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ShapeAttachmentTest extends TestCase
{

	private const NUMMERAANDUIDING = 'https://lod.gemeentelijkgegevensmodel.nl/kern/bag/nummeraanduiding';

	private const GGM_URL = 'https://raw.githubusercontent.com/Gemeente-Delft/Gemeentelijk-Gegevensmodel/v3.0.0/v3.0.0/linked%20data/Gemeentelijk%20Gegevensmodel%20Linked%20Data-shapes.ttl';

	/**
	 * What the schema update path was asked to store, per call.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The attachment, writing through a recording schema writer.
	 *
	 * @return ShapeAttachment The subject.
	 */
	private function attachment(): ShapeAttachment {
		$writer = $this->createMock(SchemaMapperInterface::class);
		$writer->method('updateFromArray')->willReturnCallback(
			function (int $id, array $object): Schema {
				$this->saved[] = ['id' => $id] + $object;
				return self::schema(configuration: $object['configuration']);
			}
		);

		$slicing = new ShapeSlicing(parser: new ShapesParser(parser: new RdfDocumentParser()), slicer: new ShapeSlicer());

		return new ShapeAttachment(slicing: $slicing, schemas: $writer);
	}//end attachment()

	/**
	 * A schema with a configuration.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Schema The schema.
	 */
	private static function schema(array $configuration): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	/**
	 * The recorded GGM excerpt, as the provider hands it over.
	 *
	 * @return ShapesDocument The document.
	 */
	private static function ggm(): ShapesDocument {
		return new ShapesDocument(
			body: (string) file_get_contents(__DIR__.'/../../../fixtures/shacl/ggm-nummeraanduiding-excerpt.ttl'),
			about: [
				'format' => 'turtle',
				'source' => [
					'kind' => 'provider',
					'provider' => 'ggm',
					'url' => self::GGM_URL,
					'version' => 'v3.0.0',
					'license' => ['spdx' => 'EUPL-1.2'],
					'unexpected' => 'dropped',
				],
			]
		);
	}//end ggm()

	/**
	 * The GGM shapes attach as one slice with provenance, and the mode becomes enforce.
	 *
	 * @return void
	 */
	public function testAttachTheGgmShapes(): void {
		$document = self::ggm();

		$this->attachment()->attach(schema: self::schema(configuration: ['x-rdf-class' => self::NUMMERAANDUIDING]), document: $document->with(about: ['userId' => 'admin']));

		$this->assertCount(1, $this->saved);
		$this->assertSame(7, $this->saved[0]['id']);
		$shacl = $this->saved[0]['configuration']['shacl'];
		$this->assertSame('enforce', $shacl['mode']);
		$this->assertSame(self::NUMMERAANDUIDING, $this->saved[0]['configuration']['x-rdf-class'], 'the rest of the configuration is kept');
		$this->assertCount(1, $shacl['shapes']);

		$slice = $shacl['shapes'][0];
		$this->assertContains(self::NUMMERAANDUIDING, $slice['targetIris']);
		$this->assertLessThan(50, $slice['shapeCount']);
		$this->assertLessThan(65536, strlen($slice['body']));
		$this->assertSame('Nummeraanduiding', $slice['title']);
		$this->assertSame('turtle', $slice['format']);
		$this->assertSame(hash('sha256', $document->body), $slice['sha256']);
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $slice['uuid']);
		$this->assertSame('provider', $slice['source']['kind']);
		$this->assertSame(self::GGM_URL, $slice['source']['url']);
		$this->assertSame('v3.0.0', $slice['source']['version']);
		$this->assertSame('EUPL-1.2', $slice['source']['license']['spdx']);
		$this->assertSame('admin', $slice['source']['importedBy']);
		$this->assertArrayHasKey('fetchedAt', $slice['source']);
		$this->assertArrayNotHasKey('unexpected', $slice['source']);
	}//end testAttachTheGgmShapes()

	/**
	 * A chosen warn mode stands, and a schema already in warn stays there.
	 *
	 * @return void
	 */
	public function testAWarnModeIsKept(): void {
		$attachment = $this->attachment();

		$attachment->attach(schema: self::schema(configuration: ['x-rdf-class' => self::NUMMERAANDUIDING]), document: self::ggm()->with(about: ['mode' => 'warn']));
		$attachment->attach(schema: self::schema(configuration: ['x-rdf-class' => self::NUMMERAANDUIDING, 'shacl' => ['mode' => 'warn']]), document: self::ggm());

		$this->assertSame('warn', $this->saved[0]['configuration']['shacl']['mode']);
		$this->assertSame('warn', $this->saved[1]['configuration']['shacl']['mode']);
	}//end testAWarnModeIsKept()

	/**
	 * A file whose only shape targets another class is refused, and nothing is saved.
	 *
	 * @return void
	 */
	public function testAFileTargetingAnotherClassIsRefused(): void {
		$turtle = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n<https://example.org/OrgShape> a sh:NodeShape ; sh:targetClass <https://example.org/Organisation> .\n";

		try {
			$this->attachment()->attach(
				schema: self::schema(configuration: ['x-rdf-class' => 'https://example.org/Person']),
				document: new ShapesDocument(body: $turtle, about: ['format' => 'turtle', 'userId' => 'admin'])
			);
			$this->fail('The file was attached.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame('shapes_no_target', $refusal->getErrorCode());
			$this->assertSame(['classIri' => 'https://example.org/Person', 'targetsFound' => ['https://example.org/Organisation']], $refusal->getDetail());
		}

		$this->assertSame([], $this->saved, 'the schema\'s configuration is unchanged');
	}//end testAFileTargetingAnotherClassIsRefused()

	/**
	 * The class IRI may come from configuration.jsonld.type; a schema with neither is refused.
	 *
	 * @return void
	 */
	public function testTheClassIriComesFromJsonLdTypeOrTheAttachIsRefused(): void {
		$turtle = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n<https://example.org/PShape> a sh:NodeShape ; sh:targetClass <https://example.org/Person> .\n";
		$attachment = $this->attachment();

		$attachment->attach(schema: self::schema(configuration: ['jsonld' => ['type' => 'https://example.org/Person']]), document: new ShapesDocument(body: $turtle));
		$this->assertSame('Person', $this->saved[0]['configuration']['shacl']['shapes'][0]['title']);

		$this->expectException(ShaclConfigurationException::class);
		$attachment->attach(schema: self::schema(configuration: ['jsonld' => ['type' => 'Person']]), document: new ShapesDocument(body: $turtle));
	}//end testTheClassIriComesFromJsonLdTypeOrTheAttachIsRefused()

	/**
	 * A refresh of an unchanged document reports no change and saves nothing.
	 *
	 * @return void
	 */
	public function testRefreshReportsNoChange(): void {
		$document   = self::ggm();
		$attachment = $this->attachment();
		$schema     = $attachment->attach(schema: self::schema(configuration: ['x-rdf-class' => self::NUMMERAANDUIDING]), document: $document->with(about: ['userId' => 'admin']));
		$uuid       = $schema->getConfiguration()['shacl']['shapes'][0]['uuid'];

		$result = $attachment->refresh(schema: $schema, document: $document->with(about: ['shape' => $uuid]));

		$this->assertFalse($result['changed']);
		$this->assertSame(hash('sha256', $document->body), $result['sha256']);
		$this->assertCount(1, $this->saved, 'only the attach saved');
	}//end testRefreshReportsNoChange()

	/**
	 * A refresh of a changed document re-slices it in place, keeping the uuid.
	 *
	 * @return void
	 */
	public function testRefreshOfAChangedDocumentReplacesTheSlice(): void {
		$attachment = $this->attachment();
		$schema     = $attachment->attach(schema: self::schema(configuration: ['x-rdf-class' => self::NUMMERAANDUIDING]), document: self::ggm()->with(about: ['userId' => 'admin']));
		$uuid       = $schema->getConfiguration()['shacl']['shapes'][0]['uuid'];
		$changed    = new ShapesDocument(body: self::ggm()->body."\n# a new release\n", about: ['format' => 'turtle', 'source' => self::ggm()->source, 'shape' => $uuid]);

		$result = $attachment->refresh(schema: $schema, document: $changed);

		$this->assertTrue($result['changed']);
		$slices = $this->saved[1]['configuration']['shacl']['shapes'];
		$this->assertCount(1, $slices);
		$this->assertSame($uuid, $slices[0]['uuid']);
		$this->assertSame(hash('sha256', $changed->body), $slices[0]['sha256']);
	}//end testRefreshOfAChangedDocumentReplacesTheSlice()

	/**
	 * A slice is removed by uuid; an unknown uuid is shape_not_found.
	 *
	 * @return void
	 */
	public function testRemoveASlice(): void {
		$attachment = $this->attachment();
		$schema     = $attachment->attach(schema: self::schema(configuration: ['x-rdf-class' => self::NUMMERAANDUIDING]), document: self::ggm()->with(about: ['userId' => 'admin']));
		$uuid       = $schema->getConfiguration()['shacl']['shapes'][0]['uuid'];

		$attachment->remove(schema: $schema, uuid: $uuid);
		$this->assertSame([], $this->saved[1]['configuration']['shacl']['shapes']);

		try {
			$attachment->remove(schema: $schema, uuid: 'no-such-slice');
			$this->fail('An unknown slice was removed.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame('shape_not_found', $refusal->getErrorCode());
			$this->assertSame(['shape' => 'no-such-slice'], $refusal->getDetail());
		}
	}//end testRemoveASlice()
}//end class
