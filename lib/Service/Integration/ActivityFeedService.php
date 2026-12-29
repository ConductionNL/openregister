<?php

/**
 * The activity leaf's feed for one object: the sources, fetched and merged.
 *
 * 🔑 {@see ActivityFeedMerge} DECIDES THE ORDER; THIS CLASS FETCHES. Keeping
 * the two apart is what lets every rule about order, bounds, cursors and the
 * read filter be driven without a database, and it is why that engine's tests
 * need no Nextcloud at all.
 *
 * 🔴 WHAT THIS CLASS FETCHES ITSELF IS WHAT IT OWNS. The audit trail is
 * OpenRegister's own table, so it is read here. The other four sources belong
 * to other owners — NC Activity to the Activity app through its provider,
 * files, notes and mail to their own leaves — and they are handed IN by the
 * caller that already holds them. A service that reached into four other
 * apps' tables to build one list would be four integrations nobody declared,
 * and each of them would break silently on an instance without that app.
 *
 * 🔴 THE TRAIL IS READ THROUGH THE OBJECT'S HISTORY FOR THIS CALLER. The
 * audit rows come from the readable object history (ReadableObjectHistoryInterface::page()), so the object is read
 * with the caller's RBAC and organisation, the doelbinding guard runs, and a
 * summary names only the properties the caller may see. A caller who may not
 * read the object gets no audit rows. Whether this caller may see the object
 * at all is still decided by the object read that got them here, and on a
 * schema that configures no authorization that read is open to every
 * authenticated account.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadableObjectHistoryInterface;
use OCA\OpenRegister\Service\Integration\Providers\ActivityProvider;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds the merged activity feed for one object.
 *
 * @spec openspec/specs/integration-activity/spec.md
 */
class ActivityFeedService {

	/**
	 * The history page size that means "the whole trail".
	 */
	private const WHOLE_TRAIL = PHP_INT_MAX;

	/**
	 * Constructor.
	 *
	 * @param ActivityFeedMerge $merge    Decides order, bounds and the cursor.
	 * @param ReadableObjectHistoryInterface $history The object's history, as this caller is given it.
	 * @param ActivityProvider  $activity The NC Activity rows marked for this object.
	 * @param LoggerInterface   $logger   Logger.
	 */
	public function __construct(
		private readonly ActivityFeedMerge $merge,
		private readonly ReadableObjectHistoryInterface $history,
		private readonly ActivityProvider $activity,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * One page of the merged feed.
	 *
	 * @param ActivityFeedObject  $object  The object: register slug, schema slug and uuid.
	 * @param ActivityFeedOptions $options How the page is cut, and the rows handed in for `file`, `note`, `mail`.
	 *
	 * @return array{rows:array<int,array<string,mixed>>,nextCursor:?int,counts:array<string,int>,degraded:array<int,string>}
	 *         The page, plus the sources that could not be read.
	 *
	 * @spec openspec/specs/integration-activity/spec.md
	 */
	public function page(ActivityFeedObject $object, ActivityFeedOptions $options = new ActivityFeedOptions()): array {
		$sources = $this->handedInSources(handedIn: $options->handedIn);
		$sources['audit'] = $this->auditSource(object: $object, criteria: $options->criteria);
		$sources['activity'] = $this->activitySource(object: $object);

		return $this->mergedPage(sources: $sources, options: $options->criteria);
	}//end page()

	/**
	 * Merge the sources into one page and name the ones that could not be read.
	 *
	 * @param array<string,array<int,array<string,mixed>>|null> $sources The rows per source, null when unreadable.
	 * @param array<string,mixed>                               $options The caller's options.
	 *
	 * @return array{rows:array<int,array<string,mixed>>,nextCursor:?int,counts:array<string,int>,degraded:array<int,string>}
	 */
	private function mergedPage(array $sources, array $options): array {
		$degraded = array_keys(array_filter($sources, static fn (?array $rows): bool => $rows === null));
		$sources = array_map(static fn (?array $rows): array => ($rows ?? []), $sources);

		$page = $this->merge->page(bySource: $sources, options: $options);
		$page['degraded'] = $degraded;

		return $page;
	}//end mergedPage()

	/**
	 * The rows of the sources this service does not own, as handed in.
	 *
	 * Only the `file`, `note` and `mail` kinds are taken, and only when their
	 * rows are a list; anything else contributes nothing.
	 *
	 * @param array<string,mixed> $handedIn Rows for sources this service does not own.
	 *
	 * @return array<string,array<int,array<string,mixed>>> The rows per handed-in kind.
	 */
	private function handedInSources(array $handedIn): array {
		$sources = [];
		foreach (['file', 'note', 'mail'] as $kind) {
			$sources[$kind] = [];
			if (is_array($handedIn[$kind] ?? null) === true) {
				$sources[$kind] = $handedIn[$kind];
			}
		}

		return $sources;
	}//end handedInSources()

	/**
	 * The audit source, or null when it could not be read.
	 *
	 * A source that could not be read is NAMED rather than merged as
	 * nothing. An empty audit list and an unreadable one render the same
	 * way, and only one of them means the object has no history.
	 *
	 * @param ActivityFeedObject  $object   The object's register, schema and uuid.
	 * @param array<string,mixed> $criteria The caller's options.
	 *
	 * @return array<int,array<string,mixed>>|null The rows, or null when unreadable.
	 */
	private function auditSource(ActivityFeedObject $object, array $criteria): ?array {
		try {
			return $this->bounded(
				rows: $this->auditRows(object: $object),
				criteria: $criteria
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ActivityFeedService] the audit trail could not be read for the merged feed',
				['objectId' => $object->id, 'exception' => $e->getMessage()]
			);

			return null;
		}
	}//end auditSource()

	/**
	 * The NC Activity source, or null when it could not be read.
	 *
	 * @param ActivityFeedObject $object The object's register, schema and uuid.
	 *
	 * @return array<int,array<string,mixed>>|null The rows, or null when unreadable.
	 */
	private function activitySource(ActivityFeedObject $object): ?array {
		try {
			return $this->activity->list(
				ref: new ObjectRef(register: $object->register, schema: $object->schema, id: $object->id),
				filters: []
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ActivityFeedService] the Activity rows could not be read for the merged feed',
				['objectId' => $object->id, 'exception' => $e->getMessage()]
			);

			return null;
		}
	}//end activitySource()

	/**
	 * The object's own audit rows, bounded and in the merge's shape.
	 *
	 * READS ARE FETCHED, not filtered out here. The toggle belongs to the
	 * merge, which is the one place that decides what a page holds; dropping
	 * them at the query would make the toggle unable to bring them back
	 * without a second, differently shaped read.
	 *
	 * The history is asked for the whole trail: the readable object history reads
	 * and redacts the whole trail before it pages anyway, so a limit there
	 * saves nothing, and a limit taken BEFORE hidden reads and the cursor are
	 * applied spends the page on rows the reader never sees (see bounded()).
	 *
	 * @param ActivityFeedObject $object The object's register, schema and uuid.
	 *
	 * @return array<int,array<string,mixed>> The rows, newest first, or none when the caller may not read the object.
	 *
	 * @throws \OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeRefusalInterface When the schema asks for a purpose and none usable was named.
	 *
	 * @spec openspec/specs/integration-activity/spec.md
	 */
	private function auditRows(ActivityFeedObject $object): array {
		$page = $this->history->page(
			ref: new ObjectRef(register: $object->register, schema: $object->schema, id: $object->id),
			params: ['limit' => self::WHOLE_TRAIL]
		);
		if ($page === null) {
			return [];
		}

		return array_map(fn (array $entry): array => $this->auditRow(entry: $entry), array_values($page['results']));
	}//end auditRows()

	/**
	 * One audit trail entry as an activity row.
	 *
	 * @param array<string, mixed> $entry The trail entry.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function auditRow(array $entry): array {
		$action = (string)($entry['action'] ?? '');

		return [
			'id' => (string)($entry['uuid'] ?? ''),
			'action' => $action,
			'timestamp' => $this->entryTimestamp(entry: $entry),
			'actor' => (string)($entry['userName'] ?? $entry['user'] ?? ''),
			'summary' => $this->summaryOf(action: $action, changed: $this->entryChanges(entry: $entry)),
			// The trail has no page of its own to link to; the row is the
			// record. An empty url is the honest answer, and the surface
			// renders no link rather than a link to here.
			'url' => '',
		];
	}//end auditRow()

	/**
	 * When a trail entry was written, as a Unix timestamp; 0 when it cannot be read.
	 *
	 * @param array<string, mixed> $entry The trail entry.
	 *
	 * @return int The timestamp.
	 */
	private function entryTimestamp(array $entry): int {
		$timestamp = strtotime((string)($entry['created'] ?? ''));
		if ($timestamp === false) {
			return 0;
		}

		return $timestamp;
	}//end entryTimestamp()

	/**
	 * What a trail entry changed, or null when it carries no change set.
	 *
	 * @param array<string, mixed> $entry The trail entry.
	 *
	 * @return array<mixed>|null The changes.
	 */
	private function entryChanges(array $entry): ?array {
		$changed = ($entry['changed'] ?? null);
		if (is_array($changed) === false) {
			return null;
		}

		return $changed;
	}//end entryChanges()

	/**
	 * The audit rows that can appear on THIS page, cut to the per-source bound.
	 *
	 * Hidden reads, rows on or after the paging cursor and rows after `until`
	 * are dropped BEFORE the bound is taken. Taken after, a busy object's
	 * newest reads use up the bound and its writes never appear, and page two
	 * asks for the same newest rows again and the merge drops them all.
	 *
	 * @param array<int,array<string,mixed>> $rows     The audit rows, newest first.
	 * @param array<string,mixed>            $criteria The caller's options.
	 *
	 * @return array<int,array<string,mixed>> At most the per-source bound plus one.
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-reads-are-hidden-unless-asked-for
	 */
	private function bounded(array $rows, array $criteria): array {
		$includeReads = (($criteria['includeReads'] ?? false) === true);

		$kept = array_filter(
			$rows,
			static fn (array $row): bool => ($includeReads === true || $row['action'] !== ActivityFeedMerge::READ_ACTION)
				&& self::withinTime(row: $row, criteria: $criteria)
		);

		// One row past the bound, so the merge can see that more rows exist and
		// hands back a cursor; at exactly the bound a one-source feed never pages.
		return array_slice(array_values($kept), 0, ($this->merge->boundPerSource(options: $criteria) + 1));
	}//end bounded()

	/**
	 * Whether a row's timestamp lies before `before` and at or before `until`, where each is set.
	 *
	 * @param array<string, mixed> $row      The feed row.
	 * @param array<string, mixed> $criteria The query criteria.
	 *
	 * @return bool True when the row is within the time bounds.
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-reads-are-hidden-unless-asked-for
	 */
	private static function withinTime(array $row, array $criteria): bool {
		$before = ($criteria['before'] ?? null);
		$until  = ($criteria['until'] ?? null);

		return (is_int($before) === false || $row['timestamp'] < $before)
			&& (is_int($until) === false || $row['timestamp'] <= $until);
	}//end withinTime()

	/**
	 * One line about what an audit entry did.
	 *
	 * The field names and not their values: a summary that printed what a
	 * field changed FROM and TO would put the contents of a protected field
	 * into a feed that is read by everyone who can read the object.
	 *
	 * @param string     $action  The audit action.
	 * @param array|null $changed The changed map, when the entry carries one.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/specs/integration-activity/spec.md
	 */
	private function summaryOf(string $action, ?array $changed): string {
		if (is_array($changed) === false || $changed === []) {
			return $action;
		}

		$fields = array_slice(array_keys($changed), 0, 5);

		return $action . ': ' . implode(', ', $fields);
	}//end summaryOf()
}//end class
