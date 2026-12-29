<?php

/**
 * ShaclShapesBodyCheckInterface: refuses a shapes slice whose body does not parse.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Refuses a `configuration.shacl` slice whose body does not parse in its declared format.
 *
 * Core defines it and runs it in the schema configuration check; the RDF
 * parsing lives with the schema import (`RdfDocumentParser`), which
 * implements it, so a hand-edited export cannot store a broken slice.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
interface ShaclShapesBodyCheckInterface {

	/**
	 * Refuse the body when it does not parse.
	 *
	 * @param array{body: string, format: string} $slice The slice: its body and its format, turtle or jsonld.
	 * @param string                              $key   Where the slice is, such as `shapes.0`, for the refusal.
	 *
	 * @throws \InvalidArgumentException shapes_parse_failed with the line, column and parser message.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function refuseUnparseable(array $slice, string $key): void;
}//end interface
