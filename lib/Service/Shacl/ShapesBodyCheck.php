<?php

/**
 * ShapesBodyCheck: a shapes slice body must parse in its declared format.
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

use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;

/**
 * Parses a slice body with the schema import's RDF parser (Turtle, or JSON-LD
 * without remote contexts) and turns its rdf_parse_failed into
 * shapes_parse_failed, with the same line, column and message.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapesBodyCheck implements ShaclShapesBodyCheckInterface
{

	/**
	 * Constructor.
	 *
	 * @param RdfDocumentParser $parser The RDF parser.
	 */
	public function __construct(
		private readonly RdfDocumentParser $parser,
	) {
	}//end __construct()

	/**
	 * Refuse the body when it does not parse.
	 *
	 * @param array{body: string, format: string} $slice The slice: its body and its format, turtle or jsonld.
	 * @param string                              $key   Where the slice is, such as `shapes.0`.
	 *
	 * @throws ShaclConfigurationException shapes_parse_failed with the line, column and parser message.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function refuseUnparseable(array $slice, string $key): void {
		try {
			$this->parser->parse(body: $slice['body'], options: ['format' => $slice['format']]);
		} catch (SchemaFetchException $failure) {
			$where = array_intersect_key($failure->detail, ['line' => true, 'column' => true, 'message' => true]);
			throw new ShaclConfigurationException(
				errorCode: 'shapes_parse_failed',
				why: ['message' => 'The shapes in '.$key.' could not be read: '.$failure->getMessage(), 'detail' => ['key' => $key] + $where]
			);
		}
	}//end refuseUnparseable()
}//end class
