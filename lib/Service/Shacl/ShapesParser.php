<?php

/**
 * ShapesParser: a shapes document read as an RDF graph, within the attach cap.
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

use EasyRdf\Graph;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;

/**
 * Parses an attached Turtle or JSON-LD shapes document with the schema
 * import's RDF parser, so a remote JSON-LD `@context` is refused the same way.
 * A document over 8 MiB is refused before parsing (`shapes_too_large`); a
 * parse error becomes `shapes_parse_failed` with the parser's line, column
 * and message.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapesParser
{

	/**
	 * The largest shapes document that is parsed: 8 MiB (design 6.4).
	 */
	public const MAX_DOCUMENT_BYTES = 8388608;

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
	 * Parse a shapes document; its URL, when it has one, is the base for relative IRIs.
	 *
	 * @param ShapesDocument $document The document.
	 *
	 * @return Graph The shapes graph.
	 *
	 * @throws ShaclConfigurationException `shapes_too_large` or `shapes_parse_failed`.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function parse(ShapesDocument $document): Graph {
		$bytes = strlen($document->body);
		if ($bytes > self::MAX_DOCUMENT_BYTES) {
			$message = 'The shapes document is larger than 8 MiB; attach a smaller shapes file.';
			throw new ShaclConfigurationException(
				errorCode: 'shapes_too_large',
				why: ['message' => $message, 'detail' => ['bytes' => $bytes, 'limit' => self::MAX_DOCUMENT_BYTES]]
			);
		}

		try {
			return $this->parser->parse(body: $document->body, options: array_filter(['format' => $document->format, 'url' => $document->url()]));
		} catch (SchemaFetchException $failure) {
			throw self::unreadable(failure: $failure);
		}
	}//end parse()

	/**
	 * The refusal for a document the parser could not read.
	 *
	 * @param SchemaFetchException $failure The parser's rdf_parse_failed.
	 *
	 * @return ShaclConfigurationException shapes_parse_failed with line, column and message.
	 */
	private static function unreadable(SchemaFetchException $failure): ShaclConfigurationException {
		$detail = array_intersect_key($failure->detail, ['line' => true, 'column' => true, 'message' => true, 'url' => true]);

		return new ShaclConfigurationException(
			errorCode: 'shapes_parse_failed',
			why: ['message' => 'The shapes document could not be read: '.$failure->getMessage(), 'detail' => $detail]
		);
	}//end unreadable()
}//end class
