<?php

/**
 * ShapesDocument: a shapes document to attach, and where it came from.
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

/**
 * The body as posted or fetched, its format, and the source record a slice
 * keeps (`kind`, `provider`, `reference`, `url`, `version`, `license`).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
final class ShapesDocument
{

	/**
	 * Constructor.
	 *
	 * @param string               $body   The document.
	 * @param string               $format `turtle`, `jsonld` or `auto`.
	 * @param array<string, mixed> $source Where it came from: `kind` (`upload`, `url`, `provider`, `imported`) and the rest.
	 */
	public function __construct(
		public readonly string $body,
		public readonly string $format='auto',
		public readonly array $source=['kind' => 'upload'],
	) {
	}//end __construct()
}//end class
