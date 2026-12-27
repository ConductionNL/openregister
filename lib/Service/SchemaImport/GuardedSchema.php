<?php

/**
 * OpenRegister Schema Import — GuardedSchema value object.
 *
 * Property definitions after the mapping guard rails, the required names that exist, and what the guard rails changed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

/**
 * The output of `OpenRegisterMapper::guard()`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
final class GuardedSchema {
	/**
	 * The guarded property definitions keyed by name.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public readonly array $properties;

	/**
	 * The source's required names that exist as properties.
	 *
	 * @var array<int, string>
	 */
	public readonly array $required;

	/**
	 * What the guard rails changed, with the property path.
	 *
	 * @var array<int, array{path: string, message: string}>
	 */
	public readonly array $warnings;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: properties, required, warnings.
	 */
	public function __construct(array $record) {
		$this->properties = $record['properties'];
		$this->required = $record['required'];
		$this->warnings = $record['warnings'];
	}//end __construct()
}//end class
