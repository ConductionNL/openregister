<?php

/**
 * OpenRegister Schema Import — the user's decision per reference: import too, use an existing schema, or inline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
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

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;

/**
 * Checks that every reference of a preview is decided and builds the relation property a bound
 * or imported reference becomes (ValidateObject: a string $ref with related-object handling, or
 * array items {"$ref": slug, "format": "uuid"}).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class ReferencePlan {

	/**
	 * Constructor.
	 *
	 * @param array<string, array<string, string>> $plan Per property name or resolved URL: mode and, when bound, schema.
	 */
	public function __construct(
		private readonly array $plan
	) {
	}//end __construct()

	/**
	 * The decision for a reference: by property name first, then by resolved URL.
	 *
	 * @param array<string, mixed> $reference A reference-list entry.
	 *
	 * @return array<string, string>|null mode and schema, or null when undecided.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function decision(array $reference): ?array {
		$decision = $this->plan[(string) ($reference['property'] ?? '')] ?? ($this->plan[(string) ($reference['resolvedUrl'] ?? '')] ?? null);
		if (is_array($decision) === false || $this->complete(decision: $decision) === false) {
			return null;
		}

		return $decision;
	}//end decision()

	/**
	 * Refuse while any reference is undecided.
	 *
	 * @param array<int, array<string, mixed>> $references The reference list.
	 *
	 * @return void
	 *
	 * @throws SchemaFetchException reference_plan_required (409) listing the undecided references.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function assertDecided(array $references): void {
		$undecided = array_values(array_filter($references, fn (array $reference): bool => $this->decision(reference: $reference) === null));
		if ($undecided === []) {
			return;
		}

		throw new SchemaFetchException(record: [
			'errorCode' => 'reference_plan_required',
			'httpStatus' => 409,
			'message' => 'Choose for each reference whether to import it too, use an existing schema or inline it.',
			'detail' => ['references' => $undecided],
		]);
	}//end assertDecided()

	/**
	 * The relation property a bound or imported reference becomes.
	 *
	 * @param array<string, mixed> $reference A reference-list entry (property, array, title).
	 * @param string               $slug      The local schema slug it points at.
	 *
	 * @return array<string, mixed> The OpenRegister relation property.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function relation(array $reference, string $slug): array {
		$single = ['type' => 'string', 'format' => 'uuid', '$ref' => $slug, 'objectConfiguration' => ['handling' => 'related-object']];
		if (($reference['array'] ?? false) !== true) {
			return $single + ['title' => (string) ($reference['title'] ?? '')];
		}

		return ['type' => 'array', 'title' => (string) ($reference['title'] ?? ''), 'items' => $single];
	}//end relation()

	/**
	 * Whether a decision names a known mode, and a schema when bound.
	 *
	 * @param array<string, mixed> $decision The decision.
	 *
	 * @return bool True when complete.
	 */
	private function complete(array $decision): bool {
		$mode = $decision['mode'] ?? null;
		if ($mode === 'bound') {
			return is_string($decision['schema'] ?? null) === true && $decision['schema'] !== '';
		}

		return in_array($mode, ['imported', 'inline'], true);
	}//end complete()

}//end class
