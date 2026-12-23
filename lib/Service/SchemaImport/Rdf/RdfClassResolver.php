<?php

/**
 * OpenRegister RDF Class Resolver
 *
 * Resolves a class reference to a class IRI of a document.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;

use EasyRdf\Graph;
use OCA\OpenRegister\Exception\SchemaImportException;

/**
 * Accepts a full class IRI or a bare local name.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfClassResolver
{

    /**
     * Resolves a reference (full IRI, or a bare name) to a class IRI of the document.
     *
     * @param Graph  $graph     The graph.
     * @param string $reference The reference.
     *
     * @return string The class IRI.
     *
     * @throws SchemaImportException When no class matches.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SchemaImportException is built through its named constructor.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    public function resolve(Graph $graph, string $reference): string
    {
        $ids = array_map('strval', array_column((new RdfClassIndex())->search(graph: $graph, query: ''), 'id'));
        if (in_array($reference, $ids, true) === true) {
            return $reference;
        }

        // A bare name: the first class whose local name matches.
        $names = new RdfLocalName();
        foreach ($ids as $id) {
            if ($names->of(iri: $id) === $names->of(iri: $reference)) {
                return $id;
            }
        }

        throw SchemaImportException::unknownReference($reference, RdfImporter::DIALECT);
    }//end resolve()
}//end class
