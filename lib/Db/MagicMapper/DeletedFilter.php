<?php

/**
 * DeletedFilter — what a read of the deleted list is narrowed to (incremental-sync-for-api-consumers D-2).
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
 * A register, a schema and a deletion moment the deleted list is narrowed to.
 *
 * The register and schema pick the magic tables to scan; the moment keeps the
 * rows whose deletion is at or after it. The moment is compared after parsing
 * each row's marker, not as text in SQL: `deletedAt` is stored as ISO 8601
 * with the writer's offset, and a row written before the marker was JSON holds
 * a bare timestamp, so a text comparison would order some rows wrongly.
 *
 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
 */
final class DeletedFilter {

	/**
	 * Only rows deleted at or before this moment, or every row; set with until().
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $deletedUntil = null;

	/**
	 * Only rows this user deleted, or every row; set with by().
	 *
	 * @var string|null
	 */
	private ?string $deletedBy = null;

	/**
	 * Constructor.
	 *
	 * @param int|null               $registerId   Only this register's tables, or every register.
	 * @param int|null               $schemaId     Only this schema's tables, or every schema.
	 * @param DateTimeImmutable|null $deletedSince Only rows deleted at or after this moment, or every row.
	 */
	public function __construct(
		public readonly ?int $registerId=null,
		public readonly ?int $schemaId=null,
		public readonly ?DateTimeImmutable $deletedSince=null,
	) {
	}//end __construct()

	/**
	 * Whether a magic table is in scope.
	 *
	 * @param array{registerId: int, schemaId: int} $table The table's register and schema.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
	 */
	public function admitsTable(array $table): bool {
		if ($this->registerId !== null && (int)$table['registerId'] !== $this->registerId) {
			return false;
		}

		return $this->schemaId === null || (int)$table['schemaId'] === $this->schemaId;
	}//end admitsTable()

	/**
	 * Whether a row's `_deleted` marker is inside the deletion window: at or
	 * after `deletedSince`, and at or before the `until()` moment.
	 *
	 * A marker whose deletion moment cannot be read is not admitted when a
	 * moment is asked for: it cannot be shown to be inside the window.
	 *
	 * @param mixed $marker The raw `_deleted` column value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
	 */
	public function admitsMarker(mixed $marker): bool {
		if ($this->readsMarkers() === false) {
			return true;
		}

		return $this->admitsDeleter(marker: $marker) && $this->admitsMoment(deletedAt: self::deletedAt(marker: $marker));
	}//end admitsMarker()

	/**
	 * Whether the marker's deleter is the one asked for, or no deleter was asked for.
	 *
	 * @param mixed $marker The raw `_deleted` column value.
	 *
	 * @return bool
	 */
	private function admitsDeleter(mixed $marker): bool {
		return $this->deletedBy === null || DeletionMoment::deleter(marker: $marker) === $this->deletedBy;
	}//end admitsDeleter()

	/**
	 * Whether a deletion moment lies in the window; an unreadable moment is admitted only when no window is asked for.
	 *
	 * @param DateTimeImmutable|null $deletedAt The deletion moment, null when it cannot be read.
	 *
	 * @return bool
	 */
	private function admitsMoment(?DateTimeImmutable $deletedAt): bool {
		if ($deletedAt === null) {
			return $this->hasWindow() === false;
		}

		return $this->afterSince(deletedAt: $deletedAt) && $this->beforeUntil(deletedAt: $deletedAt);
	}//end admitsMoment()

	/**
	 * Whether a deletion window was asked for at all.
	 *
	 * @return bool
	 */
	private function hasWindow(): bool {
		return $this->deletedSince !== null || $this->deletedUntil !== null;
	}//end hasWindow()

	/**
	 * Whether a deletion moment is at or after the window's start, or the window has no start.
	 *
	 * @param DateTimeImmutable $deletedAt The deletion moment.
	 *
	 * @return bool
	 */
	private function afterSince(DateTimeImmutable $deletedAt): bool {
		return $this->deletedSince === null || $deletedAt >= $this->deletedSince;
	}//end afterSince()

	/**
	 * Whether a deletion moment is at or before the window's end, or the window has no end.
	 *
	 * @param DateTimeImmutable $deletedAt The deletion moment.
	 *
	 * @return bool
	 */
	private function beforeUntil(DateTimeImmutable $deletedAt): bool {
		return $this->deletedUntil === null || $deletedAt <= $this->deletedUntil;
	}//end beforeUntil()

	/**
	 * This filter, ending its deletion window at a moment.
	 *
	 * @param DateTimeImmutable $moment The last deletion moment admitted.
	 *
	 * @return self A copy whose window ends at the moment.
	 *
	 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
	 */
	public function until(DateTimeImmutable $moment): self {
		$bounded = clone $this;
		$bounded->deletedUntil = $moment;

		return $bounded;
	}//end until()

	/**
	 * This filter, admitting only rows a given user deleted.
	 *
	 * @param string $user The deleter's user id.
	 *
	 * @return self A copy that admits only that user's deletions.
	 *
	 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
	 */
	public function by(string $user): self {
		$bounded = clone $this;
		$bounded->deletedBy = $user;

		return $bounded;
	}//end by()

	/**
	 * The last deletion moment admitted, or null for an open window.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
	 */
	public function deletedUntil(): ?DateTimeImmutable {
		return $this->deletedUntil;
	}//end deletedUntil()

	/**
	 * Whether the rows themselves must be read to apply the filter.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
	 */
	public function readsMarkers(): bool {
		return $this->deletedSince !== null || $this->deletedUntil !== null || $this->deletedBy !== null;
	}//end readsMarkers()

	/**
	 * The deletion moment a marker records, or null when it records none.
	 *
	 * @param mixed $marker The JSON marker (`deletedAt`, or the older `deleted`), or a bare timestamp.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public static function deletedAt(mixed $marker): ?DateTimeImmutable {
		return DeletionMoment::of(marker: $marker);
	}//end deletedAt()
}//end class
