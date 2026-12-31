<?php

/**
 * SchemaClassIri: the RDF class a schema's objects are instances of.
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

use OCA\OpenRegister\Db\Schema;

/**
 * Reads the class IRI shapes are matched against: `configuration['x-rdf-class']`
 * (an RDF import), else `configuration.jsonld.type` when it is an absolute IRI
 * (design, "What exists").
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
final class SchemaClassIri
{

	/**
	 * The class IRI of a schema.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string|null The IRI, or null when the schema declares none.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function of(Schema $schema): ?string {
		$configuration = ($schema->getConfiguration() ?? []);
		$jsonLd        = ($configuration['jsonld'] ?? []);
		if (is_array($jsonLd) === false) {
			$jsonLd = [];
		}

		$candidates = [($configuration['x-rdf-class'] ?? null), ($jsonLd['type'] ?? null)];
		$iris          = array_filter($candidates, static fn (mixed $candidate): bool => self::isIri(candidate: $candidate));

		return (array_values($iris)[0] ?? null);
	}//end of()

	/**
	 * Whether a value is an absolute IRI (it has a scheme).
	 *
	 * @param mixed $candidate The value.
	 *
	 * @return bool True for an IRI.
	 */
	private static function isIri(mixed $candidate): bool {
		return is_string($candidate) === true && preg_match('#^[a-z][a-z0-9+.-]*:#i', $candidate) === 1;
	}//end isIri()
}//end class
