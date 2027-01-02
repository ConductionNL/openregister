<?php

/**
 * OpenRegister unknown RDF format
 *
 * Thrown when `_format` names no RDF format; the controller answers 400 unknown_format with the known keys.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rdf;

use InvalidArgumentException;

/**
 * An unknown `_format` key, carrying the keys that are known.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
 */
class UnknownRdfFormat extends InvalidArgumentException {

	/**
	 * Constructor.
	 *
	 * @param string             $key   The key that was asked for.
	 * @param array<int, string> $known The keys and aliases that exist.
	 */
	public function __construct(private readonly string $key, private readonly array $known) {
		parent::__construct(message: 'Unknown format "'.$key.'"; known formats: '.implode(', ', $known).'.');
	}//end __construct()

	/**
	 * The key that was asked for.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function key(): string {
		return $this->key;
	}//end key()

	/**
	 * The keys and aliases that exist.
	 *
	 * @return array<int, string> The known keys.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function known(): array {
		return $this->known;
	}//end known()
}//end class
