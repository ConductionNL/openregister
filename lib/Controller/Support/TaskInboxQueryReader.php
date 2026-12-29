<?php

/**
 * OpenRegister TaskInboxQueryReader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Db\TaskInboxAnchor;
use OCA\OpenRegister\Db\TaskInboxDueWindow;
use OCA\OpenRegister\Db\TaskInboxFilter;
use OCA\OpenRegister\Db\TaskInboxOrder;
use OCA\OpenRegister\Db\TaskInboxSelection;
use OCA\OpenRegister\Kernel\Contracts\Core\DateInputParserInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Reads an inbox listing's raw query parameters into the parts of its
 * criteria: the filter, the anchor, the order and the due window.
 *
 * Stateless: the clock instant of the overdue filter and the caller's
 * audience stay with TaskController, which owns the session and the
 * temporal projection. Extracted from TaskController so the controller
 * stays a thin HTTP surface (phpmd ExcessiveClassLength).
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskInboxQueryReader {

	/**
	 * Whether a listing is anchored to one record or one run.
	 *
	 * An anchored list is the one a record's tasks tab works in place, so its
	 * rows carry each task's form, as the single read does. The open inbox
	 * does not: its rows open the task, whose read carries the form, and a
	 * form per row there would read every row's run and graph for nothing.
	 *
	 * @param ListQuery $query The listing.
	 *
	 * @return bool True when `objectUuid` or `runUuid` names an anchor.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-rendered-form-carries-the-declarations-required-flags-and-order
	 */
	public static function isAnchored(ListQuery $query): bool {
		return self::trimmedOrNull(value: $query->filters['objectUuid']) !== null
			|| self::trimmedOrNull(value: $query->filters['runUuid']) !== null;
	}//end isAnchored()

	/**
	 * What an inbox listing selects: its filter, due window, anchor and order.
	 *
	 * `_search` narrows the listing to the tasks whose title or description
	 * holds every word of it, in the datastore (the same term the unified
	 * search provider already passes).
	 *
	 * @param ListQuery          $query The listing.
	 * @param TaskInboxDueWindow $due   The due window and overdue instant.
	 *
	 * @return TaskInboxSelection The selection.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public static function selection(ListQuery $query, TaskInboxDueWindow $due): TaskInboxSelection {
		return new TaskInboxSelection(
			filter: self::inboxFilter(filters: $query->filters),
			window: $due,
			anchor: self::inboxAnchor(filters: $query->filters),
			order: self::inboxOrder(query: $query)
		);
	}//end selection()

	/**
	 * The inbox filter of a listing: states, terminal flag, priority, kind and search term.
	 *
	 * @param array<string, mixed> $filters The listing's filters.
	 *
	 * @return TaskInboxFilter The filter.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private static function inboxFilter(array $filters): TaskInboxFilter {
		return new TaskInboxFilter(
			states: self::stateList(state: $filters['state']),
			isTerminal: self::flagOrNull(value: $filters['isTerminal']),
			priority: $filters['priority'],
			kind: self::trimmedOrNull(value: $filters['kind']),
			term: self::trimmedOrNull(value: $filters['_search'])
		);
	}//end inboxFilter()

	/**
	 * The inbox anchor of a listing: the object, run, flow and node it is scoped to.
	 *
	 * @param array<string, mixed> $filters The listing's filters.
	 *
	 * @return TaskInboxAnchor The anchor.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private static function inboxAnchor(array $filters): TaskInboxAnchor {
		return new TaskInboxAnchor(
			objectUuid: $filters['objectUuid'],
			runUuid: self::trimmedOrNull(value: $filters['runUuid']),
			includeBlocked: self::isTrue(value: $filters['includeBlocked']),
			flowId: self::trimmedOrNull(value: $filters['flow']),
			nodeId: self::trimmedOrNull(value: $filters['node'])
		);
	}//end inboxAnchor()

	/**
	 * The order of an inbox listing: its sort key and direction, and
	 * whether open tasks come first.
	 *
	 * @param ListQuery $query The listing.
	 *
	 * @return TaskInboxOrder The order.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-can-list-open-tasks-before-finished-ones
	 */
	private static function inboxOrder(ListQuery $query): TaskInboxOrder {
		return new TaskInboxOrder(
			sort: (string)array_key_first($query->sort),
			sortDescending: in_array('desc', $query->sort, true),
			openFirst: self::isTrue(value: $query->filters['openFirst'])
		);
	}//end inboxOrder()

	/**
	 * The states a comma-separated `state` lists, blanks dropped.
	 *
	 * @param string|null $state The parameter.
	 *
	 * @return array<int, string> The states; none for an absent or blank parameter.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private static function stateList(?string $state): array {
		if ($state === null || trim($state) === '') {
			return [];
		}

		return array_values(array_filter(array_map('trim', explode(',', $state))));
	}//end stateList()

	/**
	 * A boolean query parameter, or null when it is absent.
	 *
	 * @param string|null $value The parameter.
	 *
	 * @return bool|null The value ('true'/'1'/'yes'/'on' are true), or null.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private static function flagOrNull(?string $value): ?bool {
		if ($value === null) {
			return null;
		}

		return filter_var($value, FILTER_VALIDATE_BOOLEAN);
	}//end flagOrNull()

	/**
	 * Whether a boolean query parameter is present and true.
	 *
	 * @param string|null $value The parameter.
	 *
	 * @return bool True for 'true'/'1'/'yes'/'on'.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public static function isTrue(?string $value): bool {
		return $value !== null && filter_var($value, FILTER_VALIDATE_BOOLEAN) === true;
	}//end isTrue()

	/**
	 * A query parameter that anchors a read, or null when it says nothing.
	 *
	 * 🔴 AN EMPTY STRING IS NOT AN ANCHOR. A query string carries
	 * `?runUuid=` as `''`, never as null, and `''` reaching the criteria
	 * would be applied as a real predicate — `run_uuid = ''` matches no row,
	 * so a tab that forgot to fill the uuid in would report a run as having
	 * asked nobody rather than reporting that it asked nothing of the server.
	 *
	 * @param string|null $value The raw parameter.
	 *
	 * @return string|null The trimmed value, or null when it is blank.
	 */
	private static function trimmedOrNull(?string $value): ?string {
		if ($value === null) {
			return null;
		}

		$trimmed = trim($value);
		if ($trimmed === '') {
			return null;
		}

		return $trimmed;
	}//end trimmedOrNull()

	/**
	 * An ISO-8601 instant, or null.
	 *
	 * Null for an absent value AND for an unparseable one: the caller
	 * distinguishes the two, because a dropped date filter WIDENS the result
	 * set and a list quietly showing more than was asked for is worse than a
	 * refusal.
	 *
	 * @param string|null              $value The raw query value.
	 * @param DateInputParserInterface $dates Parses the instant.
	 *
	 * @return DateTime|null The instant, or null.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private static function parseInstant(?string $value, DateInputParserInterface $dates): ?DateTime {
		$raw = trim((string)($value ?? ''));
		if ($raw === '') {
			return null;
		}

		$instant = $dates->normalize(value: $raw);
		if ($instant === null) {
			return null;
		}

		return DateTime::createFromImmutable($instant);
	}//end parseInstant()

	/**
	 * Parse both ends of a due window, or name the one that is wrong.
	 *
	 * Extracted from `index()` rather than inlined: two parses and two
	 * guards took that method's NPath complexity from 162 to 324, over
	 * phpmd's threshold of 200. The rule is right — `index()` is already a
	 * long parameter funnel — so the parsing moves out instead of the
	 * threshold moving up.
	 *
	 * 🔴 An UNPARSEABLE instant is REFUSED, not dropped. A dropped date
	 * filter WIDENS the result set, and a task list quietly showing more
	 * than was asked for is exactly the failure this endpoint's scope rules
	 * exist to prevent.
	 *
	 * @param array<string, string|null> $filters The list filters; dueAfter and dueBefore are the raw bounds.
	 * @param DateInputParserInterface   $dates   Parses the two bounds.
	 *
	 * @return array{after: DateTime|null, before: DateTime|null, error: string|null}
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public static function dueWindow(array $filters, DateInputParserInterface $dates): array {
		$dueAfter  = ($filters['dueAfter'] ?? null);
		$dueBefore = ($filters['dueBefore'] ?? null);
		$after     = self::parseInstant(value: $dueAfter, dates: $dates);
		if (self::isUnparsed(raw: $dueAfter, parsed: $after) === true) {
			return ['after' => null, 'before' => null, 'error' => 'dueAfter is not a valid instant'];
		}

		$before = self::parseInstant(value: $dueBefore, dates: $dates);
		if (self::isUnparsed(raw: $dueBefore, parsed: $before) === true) {
			return ['after' => null, 'before' => null, 'error' => 'dueBefore is not a valid instant'];
		}

		return ['after' => $after, 'before' => $before, 'error' => null];
	}//end dueWindow()

	/**
	 * Whether a bound was given but did not parse.
	 *
	 * @param string|null   $raw    The raw bound.
	 * @param DateTime|null $parsed What parseInstant() made of it.
	 *
	 * @return bool True for a given bound that is not an instant.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private static function isUnparsed(?string $raw, ?DateTime $parsed): bool {
		return $raw !== null && $parsed === null;
	}//end isUnparsed()
}//end class
