<?php

/**
 * ShapeSlicing: a shapes document turned into the slice a schema stores.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;

/**
 * Parses a document, slices it for the schema's class and builds the slice
 * entry `configuration.shacl.shapes` keeps (design 3.1): title, format, the
 * slice body as Turtle, the source document's sha256, the shape count, the
 * target IRIs and the source record with when it was fetched and by whom.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapeSlicing
{

	/**
	 * The keys a slice's `source` may carry from the document (design 3.1).
	 */
	private const SOURCE_KEYS = ['kind', 'provider', 'reference', 'url', 'version', 'license'];

	/**
	 * Constructor.
	 *
	 * @param ShapesParser $parser Reads the document.
	 * @param ShapeSlicer  $slicer Cuts the slice for the class.
	 */
	public function __construct(
		private readonly ShapesParser $parser,
		private readonly ShapeSlicer $slicer,
	) {
	}//end __construct()

	/**
	 * The slice entry for a document, without its uuid.
	 *
	 * @param Schema         $schema   The schema whose class the slice is for.
	 * @param ShapesDocument $document The document.
	 *
	 * @return array<string, mixed> The slice entry.
	 *
	 * @throws ShaclConfigurationException shapes_no_target, shapes_parse_failed or shapes_too_large.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function entryFor(Schema $schema, ShapesDocument $document): array {
		$classIri = (new SchemaClassIri())->of(schema: $schema);
		if ($classIri === null) {
			throw new ShaclConfigurationException(
				errorCode: 'shapes_no_target',
				why: [
					'message' => 'The schema has no class IRI to match shapes against; set configuration.x-rdf-class.',
					'detail' => ['classIri' => null, 'targetsFound' => []],
				]
			);
		}

		$sliced = $this->slicer->slice(shapes: $this->parser->parse(document: $document), classIri: $classIri);

		return ['title' => self::titleOf(classIri: $classIri), 'format' => 'turtle'] + self::entryOf(sliced: $sliced, document: $document);
	}//end entryFor()

	/**
	 * The rest of the entry: body, hash, counts and source.
	 *
	 * @param array{body: string, shapeCount: int, targetIris: list<string>} $sliced   The slice.
	 * @param ShapesDocument                                                 $document The document.
	 *
	 * @return array<string, mixed> The entry's other keys.
	 */
	private static function entryOf(array $sliced, ShapesDocument $document): array {
		$source = array_intersect_key($document->source, array_flip(self::SOURCE_KEYS));
		$source['fetchedAt']  = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
		$source['importedBy'] = $document->userId;

		return [
			'body' => $sliced['body'],
			'sha256' => hash('sha256', $document->body),
			'shapeCount' => $sliced['shapeCount'],
			'targetIris' => $sliced['targetIris'],
			'source' => $source,
		];
	}//end entryOf()

	/**
	 * A slice's title: the class IRI's last segment, with its first letter capitalised.
	 *
	 * @param string $classIri The class IRI.
	 *
	 * @return string The title, `Nummeraanduiding` for `.../bag/nummeraanduiding`.
	 */
	private static function titleOf(string $classIri): string {
		$tail = (string) preg_replace('/^.*[\/#]/', '', rtrim($classIri, '/#'));

		return ucfirst(rawurldecode($tail));
	}//end titleOf()
}//end class
