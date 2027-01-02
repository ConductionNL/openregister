<?php

/**
 * IdentifierSchemeProperty — the generated identifier property a scheme migration rewrites: its register, schema and name.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The register, schema and property whose issued identifiers a scheme migration rewrites.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class IdentifierSchemeProperty {
	/**
	 * Constructor.
	 *
	 * @param int    $registerId The register of the objects.
	 * @param int    $schemaId   The schema whose property's format changed.
	 * @param string $property   The generated identifier property.
	 */
	public function __construct(
		public readonly int $registerId,
		public readonly int $schemaId,
		public readonly string $property,
	) {
	}//end __construct()
}//end class
