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
	 * Parse a shapes document.
	 *
	 * @param string      $body   The document.
	 * @param string      $format `turtle`, `jsonld` or `auto`.
	 * @param string|null $url    Where it came from, the base for relative IRIs.
	 *
	 * @return Graph The shapes graph.
	 *
	 * @throws ShaclConfigurationException `shapes_too_large` or `shapes_parse_failed`.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function parse(string $body, string $format='auto', ?string $url=null): Graph {
		if (strlen($body) > self::MAX_DOCUMENT_BYTES) {
			throw new ShaclConfigurationException(
				errorCode: 'shapes_too_large',
				message: 'The shapes document is larger than 8 MiB; attach a smaller shapes file.',
				detail: ['bytes' => strlen($body), 'limit' => self::MAX_DOCUMENT_BYTES]
			);
		}

		$options = ['format' => $format];
		if ($url !== null) {
			$options['url'] = $url;
		}

		try {
			return $this->parser->parse(body: $body, options: $options);
		} catch (SchemaFetchException $failure) {
			throw new ShaclConfigurationException(
				errorCode: 'shapes_parse_failed',
				message: 'The shapes document could not be read: '.$failure->getMessage(),
				detail: array_intersect_key($failure->detail, ['line' => true, 'column' => true, 'message' => true, 'url' => true])
			);
		}
	}//end parse()
}//end class
