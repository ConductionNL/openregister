<?php

/**
 * DeletedMarkerTally — what one walk over the trash's deleted markers answers.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use DateTimeImmutable;

/**
 * Counts deleted markers: in all, inside each deletion window, per deleting user, and the oldest deletion.
 *
 * Each marker is the raw `_deleted` column value of one soft-deleted row.
 * A marker that names no deleting user counts in the total and the windows
 * but under no user; a marker whose deletion moment cannot be read counts in
 * the total but in no window and never as the oldest.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
 */
final class DeletedMarkerTally {

	/**
	 * All markers seen.
	 *
	 * @var int
	 */
	private int $total = 0;

	/**
	 * The markers each window admits, by the window's key.
	 *
	 * @var array<string, int>
	 */
	private array $since;

	/**
	 * The markers per deleting user.
	 *
	 * @var array<string, int>
	 */
	private array $byDeleter = [];

	/**
	 * The earliest deletion moment seen.
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $oldest = null;

	/**
	 * Constructor.
	 *
	 * @param array<string, DeletedFilter> $windows The deletion windows, by the key their count is answered under.
	 */
	public function __construct(private readonly array $windows=[]) {
		$this->since = array_fill_keys(array_keys($windows), 0);
	}//end __construct()

	/**
	 * Count one row's deleted marker.
	 *
	 * @param mixed $marker The raw `_deleted` column value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function add(mixed $marker): void {
		$this->total++;
		$this->countWindows(marker: $marker);

		$this->countDeleter(marker: $marker);
		$this->trackOldest(marker: $marker);
	}//end add()

	/**
	 * Count the marker under its deleting user, when it records one.
	 *
	 * @param mixed $marker The raw `_deleted` column value.
	 *
	 * @return void
	 */
	private function countDeleter(mixed $marker): void {
		$deleter = self::deletedBy(marker: $marker);
		if ($deleter !== null) {
			$this->byDeleter[$deleter] = (($this->byDeleter[$deleter] ?? 0) + 1);
		}
	}//end countDeleter()

	/**
	 * Keep the marker's deletion moment when it is earlier than the oldest seen.
	 *
	 * @param mixed $marker The raw `_deleted` column value.
	 *
	 * @return void
	 */
	private function trackOldest(mixed $marker): void {
		$deletedAt = DeletionMoment::of(marker: $marker);
		if ($deletedAt !== null && ($this->oldest === null || $deletedAt < $this->oldest)) {
			$this->oldest = $deletedAt;
		}
	}//end trackOldest()

	/**
	 * Count the marker in every window that admits it.
	 *
	 * @param mixed $marker The raw `_deleted` column value.
	 *
	 * @return void
	 */
	private function countWindows(mixed $marker): void {
		foreach ($this->windows as $key => $window) {
			if ($window->admitsMarker(marker: $marker) === true) {
				$this->since[$key]++;
			}
		}
	}//end countWindows()

	/**
	 * The tally.
	 *
	 * @return array{total: int, since: array<string, int>, byDeleter: array<string, int>, oldest: DateTimeImmutable|null}
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function toArray(): array {
		return [
			'total'     => $this->total,
			'since'     => $this->since,
			'byDeleter' => $this->byDeleter,
			'oldest'    => $this->oldest,
		];
	}//end toArray()

	/**
	 * The user a marker records as the deleter, or null when it records none.
	 *
	 * @param mixed $marker The JSON marker, decoded or not, or an older bare timestamp.
	 *
	 * @return string|null
	 */
	private static function deletedBy(mixed $marker): ?string {
		$decoded = $marker;
		if (is_string($marker) === true) {
			$decoded = json_decode($marker, true);
		}

		if (is_array($decoded) === false) {
			return null;
		}

		return self::nonBlank(value: ($decoded['deletedBy'] ?? null));
	}//end deletedBy()

	/**
	 * A value as a string when it is a non-blank one, else null.
	 *
	 * @param mixed $value The value as stored.
	 *
	 * @return string|null
	 */
	private static function nonBlank(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return $value;
	}//end nonBlank()
}//end class
