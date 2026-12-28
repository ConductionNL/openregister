<?php

/**
 * OpenRegister RDF format registry
 *
 * Looks up an RDF format by its `_format` key or alias, or by media type.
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

/**
 * The lookups over the six RDF formats that negotiation needs.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) RdfFormat::cases() is how PHP lists the cases of an enum; there is nothing to inject.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
 */
class RdfFormatRegistry {

	/**
	 * Every format, in table order.
	 *
	 * @return array<int, RdfFormat> The formats.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function all(): array {
		return RdfFormat::cases();
	}//end all()

	/**
	 * The format a `_format` key or alias names, case-insensitively.
	 *
	 * @param string $key The key or alias.
	 *
	 * @return RdfFormat|null The format, or null for an unknown key.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function byKey(string $key): ?RdfFormat {
		$key = strtolower(trim($key));
		foreach (RdfFormat::cases() as $format) {
			if ($format->value === $key || in_array($key, $format->aliases(), true) === true) {
				return $format;
			}
		}

		return null;
	}//end byKey()

	/**
	 * The format served under a media type, case-insensitively.
	 *
	 * @param string $mediaType The media type without parameters.
	 *
	 * @return RdfFormat|null The format, or null when no RDF format has that type.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function byMediaType(string $mediaType): ?RdfFormat {
		$mediaType = strtolower(trim($mediaType));
		foreach (RdfFormat::cases() as $format) {
			if ($format->mediaType() === $mediaType) {
				return $format;
			}
		}

		return null;
	}//end byMediaType()

	/**
	 * Every `_format` key and alias, for the 400 unknown_format answer.
	 *
	 * @return array<int, string> The keys, in table order.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function keys(): array {
		$keys = [];
		foreach (RdfFormat::cases() as $format) {
			$keys = array_merge($keys, [$format->value], $format->aliases());
		}

		return $keys;
	}//end keys()
}//end class
