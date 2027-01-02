<?php

/**
 * IdentifierSchemeMigrationRequest — which property's identifiers to rewrite, from which format, and who asks.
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
 * A request to rewrite a property's issued identifiers from a previous format.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class IdentifierSchemeMigrationRequest {

	/**
	 * The register of the objects.
	 *
	 * @var integer
	 */
	public readonly int $registerId;

	/**
	 * The schema whose property's format changed.
	 *
	 * @var integer
	 */
	public readonly int $schemaId;

	/**
	 * The generated identifier property.
	 *
	 * @var string
	 */
	public readonly string $property;

	/**
	 * Constructor.
	 *
	 * @param IdentifierSchemeProperty $target         The register, schema and identifier property to rewrite.
	 * @param string                   $previousFormat The format the identifiers were issued in.
	 * @param string|null              $startedBy      Who starts it.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function __construct(
		IdentifierSchemeProperty $target,
		public readonly string $previousFormat,
		public readonly ?string $startedBy=null,
	) {
		$this->registerId = $target->registerId;
		$this->schemaId   = $target->schemaId;
		$this->property   = $target->property;
	}//end __construct()
}//end class
