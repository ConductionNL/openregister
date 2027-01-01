<?php

/**
 * OpenRegister SliceGraph
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Graph;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;

/**
 * One stored shapes slice parsed into a graph, without loading anything remote.
 *
 * A JSON-LD slice goes through the schema import's RdfDocumentParser, whose
 * document loader refuses every remote `@context`. EasyRdf's own JSON-LD parser
 * would fetch it, so a stored slice could make the server request a URL or read
 * a local file each time an anonymous caller reads the shapes document.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class SliceGraph {
	/**
	 * The graph of one slice.
	 *
	 * @param string $body   The slice body.
	 * @param string $format `turtle` or `jsonld`.
	 *
	 * @return Graph The parsed slice.
	 *
	 * @throws \Throwable When the slice does not parse or names a remote context.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public static function of(string $body, string $format): Graph {
		if ($format === 'jsonld') {
			return (new RdfDocumentParser())->parse(body: $body, options: ['format' => 'jsonld']);
		}

		$graph = new Graph();
		$graph->parse(data: $body, format: 'turtle');

		return $graph;
	}//end of()
}//end class
