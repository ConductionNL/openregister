<?php

/**
 * IdentifierLookup: one annotated property of one provider schema to read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\IdentifierMatch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\IdentifierMatch;

/**
 * Where one identifier lookup reads: a provider row and one of its annotated properties.
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */
final class IdentifierLookup {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $provider   The provider row.
	 * @param string               $property   The annotated property.
	 * @param bool                 $revealOnly Whether the property is shown only on request.
	 */
	public function __construct(
		public readonly array $provider,
		public readonly string $property,
		public readonly bool $revealOnly=false,
	) {
	}//end __construct()

	/**
	 * The row filters: the provider's register and schema, and the property holding exactly the value.
	 *
	 * @param string $value The number, exactly as stored.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/semantic-schema-references/spec.md
	 */
	public function filters(string $value): array {
		return ['register' => $this->provider['register'], 'schema' => $this->provider['schema'], $this->property => $value];
	}//end filters()
}//end class
