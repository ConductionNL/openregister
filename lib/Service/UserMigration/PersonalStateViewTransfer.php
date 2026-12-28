<?php

/**
 * The saved views a user migration carries: out with portable register and schema slugs, in as private views.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\UserMigration;

use OCA\OpenRegister\Kernel\Contracts\Core\PersonalStateSectionInterface;

/**
 * Carries a user's views through Search's personal-state section, and names a view this instance cannot hold.
 *
 * A view arrives private, and only when this instance holds every register and schema it names.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PersonalStateViewTransfer {

	/**
	 * The query keys that hold register and schema references, by kind of reference.
	 *
	 * @var array<string, string>
	 */
	private const REFERENCE_KEYS = [RegisterReferences::REGISTER => 'registers', RegisterReferences::SCHEMA => 'schemas'];

	/**
	 * Constructor.
	 *
	 * @param PersonalStateSectionInterface $views      Search's section of the saved views.
	 * @param RegisterReferences            $references Tells which registers and schemas this instance holds.
	 */
	public function __construct(
		private readonly PersonalStateSectionInterface $views,
		private readonly RegisterReferences $references,
	) {
	}//end __construct()

	/**
	 * The views the export holds for the user, as Search's section writes them.
	 *
	 * @param string $userId The user.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function exported(string $userId): array {
		return $this->views->export(userId: $userId);
	}//end exported()

	/**
	 * Restore one view, or report why not.
	 *
	 * @param array<string, mixed> $data   The view from the export.
	 * @param ImportTarget         $target The user on this instance and the report.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function restoreView(array $data, ImportTarget $target): void {
		$what = 'view "' . (string)($data['name'] ?? '') . '"';
		$query = $data['query'] ?? null;
		$missing = $this->missing(query: (is_array($query) === true ? $query : []));
		if ($missing !== []) {
			$target->report->skipped(what: $what, reason: 'this instance has no ' . implode(', ', $missing));
			return;
		}

		$target->store(what: $what, store: fn (): ?string => $this->views->restore(userId: $target->userId, row: $data) === true ? null : 'it could not be stored');
	}//end restoreView()

	/**
	 * The registers and schemas a view's query names that this instance does not hold, each named with its kind.
	 *
	 * @param array<mixed> $query The view's query from the export.
	 *
	 * @return list<string>
	 */
	private function missing(array $query): array {
		$missing = [];
		foreach (self::REFERENCE_KEYS as $kind => $key) {
			$references = $query[$key] ?? [];
			foreach ((is_array($references) === true ? $references : []) as $reference) {
				$slug = is_scalar($reference) === true ? (string)$reference : '';
				if ($this->references->local(kind: $kind, reference: $slug) === null) {
					$missing[] = $kind . ' ' . $slug;
				}
			}
		}

		return $missing;
	}//end missing()
}//end class
