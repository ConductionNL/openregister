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

use OCA\OpenRegister\Kernel\Contracts\Search\PortableViewsInterface;

/**
 * Turns a user's views into their portable form and restores exported views on this instance.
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
	 * @param PortableViewsInterface $views      Reads and restores the views.
	 * @param RegisterReferences     $references Translates register and schema references.
	 */
	public function __construct(
		private readonly PortableViewsInterface $views,
		private readonly RegisterReferences $references,
	) {
	}//end __construct()

	/**
	 * The views the export holds, from their stored rows.
	 *
	 * @param list<array<string, mixed>> $rows The stored rows of the user's views.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function exported(array $rows): array {
		return array_map(fn (array $row): array => $this->portableView(fields: $this->views->fields(row: $row)), $rows);
	}//end exported()

	/**
	 * A view as the export holds it.
	 *
	 * @param array<string, mixed> $fields The view's name, description, isDefault, query and presentation.
	 *
	 * @return array<string, mixed>
	 */
	private function portableView(array $fields): array {
		$fields['query'] = $this->portableQuery(query: (self::arrayOrNull(value: ($fields['query'] ?? null)) ?? []));
		return $fields;
	}//end portableView()

	/**
	 * A view's query with its register and schema references as portable slugs.
	 *
	 * @param array<mixed> $query The view's query.
	 *
	 * @return array<mixed>
	 */
	private function portableQuery(array $query): array {
		foreach (self::REFERENCE_KEYS as $kind => $key) {
			if (is_array($query[$key] ?? null) === true) {
				$query[$key] = array_map(
					fn (mixed $reference): string => $this->references->portable(kind: $kind, reference: self::reference(value: $reference)),
					array_values($query[$key])
				);
			}
		}

		return $query;
	}//end portableQuery()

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
		[$query, $missing] = $this->localQuery(query: (self::arrayOrNull(value: ($data['query'] ?? null)) ?? []));
		if ($missing !== []) {
			$target->report->skipped(what: $what, reason: 'this instance has no ' . implode(', ', $missing));
			return;
		}

		$target->store(what: $what, store: fn (): ?string => $this->insertView(fields: (['query' => $query] + $data), owner: $target->userId));
	}//end restoreView()

	/**
	 * Store a restored view as a private view of the user.
	 *
	 * @param array<string, mixed> $fields The view from the export, its query already resolved here.
	 * @param string               $owner  The user on this instance.
	 *
	 * @return null Stored; a failure throws.
	 */
	private function insertView(array $fields, string $owner): null {
		$this->views->restorePrivate(fields: $fields, owner: $owner);
		return null;
	}//end insertView()

	/**
	 * A view's query with its register and schema slugs resolved on this instance, and the references it has not.
	 *
	 * @param array<mixed> $query The view's query from the export.
	 *
	 * @return array{0: array<mixed>, 1: list<string>}
	 */
	private function localQuery(array $query): array {
		$missing = [];
		foreach (self::REFERENCE_KEYS as $kind => $key) {
			if (is_array($query[$key] ?? null) === true) {
				[$query[$key], $absent] = $this->localReferences(kind: $kind, references: array_values($query[$key]));
				$missing = array_merge($missing, $absent);
			}
		}

		return [$query, $missing];
	}//end localQuery()

	/**
	 * Register or schema slugs resolved on this instance, and those it has not, each named with its kind.
	 *
	 * @param string       $kind       RegisterReferences::REGISTER or RegisterReferences::SCHEMA.
	 * @param list<mixed>  $references The slugs from the export.
	 *
	 * @return array{0: list<mixed>, 1: list<string>}
	 */
	private function localReferences(string $kind, array $references): array {
		$local = [];
		$missing = [];
		foreach ($references as $reference) {
			$id = $this->references->local(kind: $kind, reference: self::reference(value: $reference));
			if ($id === null) {
				$missing[] = $kind . ' ' . self::reference(value: $reference);
				continue;
			}

			$local[] = $id;
		}

		return [$local, $missing];
	}//end localReferences()

	/**
	 * A register or schema reference as a string; a non-scalar is no reference.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string
	 */
	private static function reference(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end reference()

	/**
	 * An array, or null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>|null
	 */
	private static function arrayOrNull(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end arrayOrNull()
}//end class
