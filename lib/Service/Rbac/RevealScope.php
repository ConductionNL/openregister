<?php

/**
 * The schema and register a reveal entry names; either may be unknown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The schema and register ids a reveal entry records.
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */
final class RevealScope {

	/**
	 * Hold the ids.
	 *
	 * @param int|null $schemaId   The schema id, or null when unknown.
	 * @param int|null $registerId The register id, or null when unknown.
	 */
	public function __construct(
		public readonly ?int $schemaId = null,
		public readonly ?int $registerId = null
	) {
	}//end __construct()

	/**
	 * The scope of a provider row; an id that is not numeric is unknown.
	 *
	 * @param array<string, mixed> $provider The provider row (its `schema` and `register` ids).
	 *
	 * @return self
	 *
	 * @spec openspec/specs/semantic-schema-references/spec.md
	 */
	public static function ofProvider(array $provider): self {
		return new self(
			schemaId: self::idOf(value: ($provider['schema'] ?? null)),
			registerId: self::idOf(value: ($provider['register'] ?? null))
		);
	}//end ofProvider()

	/**
	 * A numeric id as an int, anything else as null.
	 *
	 * @param mixed $value The provider's id.
	 *
	 * @return int|null
	 */
	private static function idOf(mixed $value): ?int {
		if (is_numeric($value) === false) {
			return null;
		}

		return (int) $value;
	}//end idOf()
}//end class
