<?php

/**
 * The objects a recompute runs over, and who asks for it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/recompute-and-reindex-on-demand/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

/**
 * Exactly one selection: a list of ids, or the object list filters (none: the whole schema).
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class RecomputeSelection {

	/**
	 * Build a selection.
	 *
	 * @param array<int, string>|null $ids     The object ids, or null to select by filters.
	 * @param array<string, mixed>    $filters The object list filters, used when $ids is null.
	 * @param string|null             $actor   The user whose update right each object needs; null for the system.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function __construct(
		public readonly ?array $ids,
		public readonly array $filters,
		public readonly ?string $actor,
	) {
	}//end __construct()

	/**
	 * Every object of the schema, as the system (the occ command).
	 *
	 * @return self The selection.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public static function wholeSchema(): self {
		return new self(ids: null, filters: [], actor: null);
	}//end wholeSchema()

	/**
	 * These objects.
	 *
	 * @param array<int, string> $ids   The object ids.
	 * @param string|null        $actor The user asking, null for the system.
	 *
	 * @return self The selection.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public static function ofIds(array $ids, ?string $actor): self {
		return new self(ids: array_values(array_unique(array_map('strval', $ids))), filters: [], actor: $actor);
	}//end ofIds()

	/**
	 * The objects the object list filters match.
	 *
	 * @param array<string, mixed> $filters The filters.
	 * @param string|null          $actor   The user asking, null for the system.
	 *
	 * @return self The selection.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public static function ofFilters(array $filters, ?string $actor): self {
		return new self(ids: null, filters: $filters, actor: $actor);
	}//end ofFilters()

	/**
	 * The selection as a queued job argument.
	 *
	 * @return array{ids: array<int, string>|null, filters: array<string, mixed>, actor: string|null}
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function toArgument(): array {
		return ['ids' => $this->ids, 'filters' => $this->filters, 'actor' => $this->actor];
	}//end toArgument()

	/**
	 * The selection a queued job argument holds.
	 *
	 * @param array<string, mixed> $argument The argument.
	 *
	 * @return self The selection.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public static function fromArgument(array $argument): self {
		$actor = null;
		if (is_string($argument['actor'] ?? null) === true) {
			$actor = $argument['actor'];
		}

		if (is_array($argument['ids'] ?? null) === true) {
			return self::ofIds(ids: $argument['ids'], actor: $actor);
		}

		$filters = [];
		if (is_array($argument['filters'] ?? null) === true) {
			$filters = $argument['filters'];
		}

		return self::ofFilters(filters: $filters, actor: $actor);
	}//end fromArgument()
}//end class
