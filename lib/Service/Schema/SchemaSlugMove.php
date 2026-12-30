<?php

/**
 * OpenRegister Schema Slug Move
 *
 * The two slugs of one schema slug rename: the slug being left and the slug
 * that replaces it, with what follows from the pair for a reference and for
 * the list of former slugs.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

/**
 * A schema slug rename from one slug to another.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
 */
final class SchemaSlugMove {

	/**
	 * Constructor.
	 *
	 * @param string $from The slug being left.
	 * @param string $to   The slug that replaces it.
	 */
	public function __construct(
		public readonly string $from,
		public readonly string $to,
	) {
	}//end __construct()

	/**
	 * A reference to the old slug rewritten to the new one; null when it does not name the old slug.
	 *
	 * A reference names the slug bare (`melding`) or as the last segment of a
	 * path (`#/components/schemas/melding`).
	 *
	 * @param mixed $reference The `$ref` value.
	 *
	 * @return string|null The rewritten reference.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function renamed(mixed $reference): ?string {
		if (is_string($reference) === false) {
			return null;
		}

		if ($reference === $this->from) {
			return $this->to;
		}

		if (str_ends_with($reference, '/' . $this->from) === true) {
			return substr($reference, 0, -strlen($this->from)) . $this->to;
		}

		return null;
	}//end renamed()

	/**
	 * The former slugs once `from` is renamed to `to`.
	 *
	 * `from` is added at the end; `to` leaves the list, because a current slug
	 * is never also a former one (renaming back to an earlier slug).
	 *
	 * @param array<int, mixed> $former The former slugs before.
	 *
	 * @return array<int, string> The former slugs after.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function formerSlugsAfter(array $former): array {
		$after = [];
		foreach ($former as $slug) {
			if (is_string($slug) === true && $slug !== $this->from && $slug !== $this->to) {
				$after[] = $slug;
			}
		}

		$after[] = $this->from;

		return $after;
	}//end formerSlugsAfter()
}//end class
