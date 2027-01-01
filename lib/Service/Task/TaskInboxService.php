<?php

/**
 * The inbox: "what is waiting for me?", answered in one query.
 *
 * This is the capability `AwaitSignalNode` provably lacks — its answer lives
 * in `$run->getContext()['signal']`, which is not listable, not countable
 * and not poolable. Here, filtering, sorting, pagination AND the total all
 * run in the datastore over one shared predicate set
 * ({@see \OCA\OpenRegister\Db\TaskMapper}), and visibility is part of the
 * WHERE clause — never a post-filter over a wider result, because a
 * filtered-down page silently drops rows and a filtered-down total leaks
 * what it excluded (design D-9).
 *
 * Each returned row carries the subject object's identifying context
 * (register, schema, uuid, display title), fetched in ONE batch for the
 * page, so a list is readable without a second request per row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use Psr\Log\LoggerInterface;

/**
 * Lists and counts tasks for a caller, with subject context attached.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
class TaskInboxService implements TaskInboxServiceInterface {

	/**
	 * The subject context of a page of tasks.
	 *
	 * @var TaskSubjectContexts
	 */
	private readonly TaskSubjectContexts $contexts;

	/**
	 * The blocked and absence flags of a row.
	 *
	 * @var TaskRowFlagReads
	 */
	private readonly TaskRowFlagReads $rowFlags;

	/**
	 * Constructor.
	 *
	 * @param TaskMapperInterface     $tasks    The datastore queries.
	 * @param LoggerInterface         $logger   Failure reporting.
	 * @param TaskInboxSubjectSources $subjects Where a row's subject context and delivery state come
	 *                                          from; each source is optional, and an absent one leaves
	 *                                          its row fields null rather than failing the list.
	 * @param TaskInboxRowFlags       $flags    The derived per-row flags (blocked, can, absence); an
	 *                                          absent source leaves its flag at its neutral value.
	 */
	public function __construct(
		private readonly TaskMapperInterface $tasks,
		private readonly LoggerInterface $logger,
		private readonly TaskInboxSubjectSources $subjects = new TaskInboxSubjectSources(),
		private readonly TaskInboxRowFlags $flags = new TaskInboxRowFlags(),
	) {
		$this->contexts = new TaskSubjectContexts(subjects: $subjects, logger: $logger);
		$this->rowFlags = new TaskRowFlagReads(flags: $flags, logger: $logger);
	}//end __construct()

	/**
	 * One inbox page: rows with subject context and temporal projection,
	 * plus the total the SAME predicates count.
	 *
	 * The caller's identity facts (uid, group ids, admin) arrive resolved:
	 * the controller owns the session, this service owns the query. An empty
	 * uid returns nothing rather than everything — no identity, no
	 * visibility.
	 *
	 * @param TaskInboxCriteria  $criteria Scope, filters, sort and identity.
	 * @param TaskInboxPage|null $page     The page window; the first 25 when null.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int, limit: int, offset: int} The page.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	#[\Override]
	public function inbox(TaskInboxCriteria $criteria, ?TaskInboxPage $page = null): array {
		return $this->page(criteria: $criteria, page: $page, forms: null);
	}//end inbox()

	/**
	 * One inbox page whose rows also carry the form each task presents.
	 *
	 * The same page as {@see self::inbox()}, with each row merged with the
	 * resolver's description (`form`, `requireChecklist`, `behaviours`), the
	 * surface the single read already answers. A list that works its tasks in
	 * place (a record's tasks tab) then draws a task's form without a second
	 * request per row. A row whose form cannot be described keeps its other
	 * fields: the list never fails over a derived surface.
	 *
	 * @param TaskInboxCriteria         $criteria Scope, filters, sort and identity.
	 * @param TaskInboxPage|null        $page     The page window; the first 25 when null.
	 * @param TaskFormResolverInterface $forms    Describes each task's form.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int, limit: int, offset: int} The page.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-rendered-form-carries-the-declarations-required-flags-and-order
	 */
	#[\Override]
	public function inboxWithForms(TaskInboxCriteria $criteria, ?TaskInboxPage $page, TaskFormResolverInterface $forms): array {
		return $this->page(criteria: $criteria, page: $page, forms: $forms);
	}//end inboxWithForms()

	/**
	 * One inbox page, with each row's form when a resolver is given.
	 *
	 * @param TaskInboxCriteria              $criteria Scope, filters, sort and identity.
	 * @param TaskInboxPage|null             $page     The page window; the first 25 when null.
	 * @param TaskFormResolverInterface|null $forms    Describes each task's form; null leaves rows without it.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int, limit: int, offset: int} The page.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function page(TaskInboxCriteria $criteria, ?TaskInboxPage $page, ?TaskFormResolverInterface $forms): array {
		$page = ($page ?? new TaskInboxPage());

		if (trim($criteria->uid) === '') {
			return $page->envelope(results: [], total: 0);
		}

		$tasks = $this->tasks->findInbox(criteria: $criteria, page: $page->query());
		$total = $this->tasks->countInbox(criteria: $criteria);
		$listing = $this->listingFor(tasks: $tasks, caller: $criteria->uid);
		$results = [];
		foreach ($tasks as $task) {
			$results[] = array_merge($this->row(task: $task, listing: $listing), $this->rowFlags->formSurface(task: $task, forms: $forms));
		}

		return $page->envelope(results: $results, total: $total);
	}//end page()

	/**
	 * What a page of rows shares: the tasks' subjects, the moment, the open blockers and the reader.
	 *
	 * @param array<int, TaskInterface> $tasks  The page's tasks.
	 * @param string                    $caller The reader's uid.
	 *
	 * @return InboxListing
	 */
	private function listingFor(array $tasks, string $caller): InboxListing {
		$subjects = $this->contexts->contextsFor(tasks: $tasks);
		$openBlockers = $this->rowFlags->openBlockers(tasks: $tasks);

		return new InboxListing(subjects: $subjects, now: $this->rowFlags->now(), openBlockers: $openBlockers, caller: $caller);
	}//end listingFor()

	/**
	 * The inbox total for a criteria, without reading a page of rows.
	 *
	 * Exactly the `total` inbox() answers for the same criteria.
	 *
	 * @param TaskInboxCriteria $criteria Who asks and what they select.
	 *
	 * @return int The number of tasks.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	#[\Override]
	public function count(TaskInboxCriteria $criteria): int {
		if (trim($criteria->uid) === '') {
			return 0;
		}

		return $this->tasks->countInbox(criteria: $criteria);
	}//end count()

	/**
	 * One task as an API row: stored fields, DERIVED temporal projection,
	 * subject context, and a display title that is synthesized when the
	 * stored title is null — and never written back.
	 *
	 * @param TaskInterface $task    The task.
	 * @param InboxListing  $listing The subjects (context by object uuid), the clock instant for the
	 *                               projection and the open blocker uuids the listing shares.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	public function row(TaskInterface $task, InboxListing $listing): array {
		$row = $task->jsonSerialize();

		// Derived, never stored: blocked while the named blocker is open.
		$blockedBy = (string)$task->getBlockedBy();
		$row['blocked'] = ($blockedBy !== '' && in_array($blockedBy, $listing->openBlockers, true) === true);
		$row['subject'] = self::subjectIn(task: $task, subjects: $listing->subjects);
		$row['displayTitle'] = $this->displayTitle(task: $task, subject: $row['subject']);
		$row = array_merge($row, $this->derivedFields(task: $task, listing: $listing));

		// The verbs the reader may run now (record-tasks-tab D-4), only when the
		// row is read FOR someone: a notification or a job has no reader to ask.
		if ($listing->caller !== null) {
			$row['can'] = ($this->flags->verbs?->for(task: $task, caller: $listing->caller) ?? []);
		}

		return $row;
	}//end row()

	/**
	 * The fields derived for a row, in order: due, delivery (external performers only) and assignee absence.
	 *
	 * @param TaskInterface $task    The task.
	 * @param InboxListing  $listing What the page shares: the moment judged at.
	 *
	 * @return array<string, mixed>
	 */
	private function derivedFields(TaskInterface $task, InboxListing $listing): array {
		return array_merge(
			$this->rowFlags->dueFields(task: $task, now: $listing->now),
			$this->deliveryFields(task: $task),
			$this->rowFlags->absenceFields(task: $task)
		);
	}//end derivedFields()

	/**
	 * The delivery state of a task an external performer works, under `delivery`; nothing for any other task.
	 *
	 * @param TaskInterface $task The task.
	 *
	 * @return array<string, mixed>
	 */
	private function deliveryFields(TaskInterface $task): array {
		if ((string)$task->getPerformerType() !== TaskInterface::PERFORMER_EXTERNAL) {
			return [];
		}

		return ['delivery' => $this->contexts->deliveryState(task: $task)];
	}//end deliveryFields()

	/**
	 * The subject context of a task, when the listing read one.
	 *
	 * @param TaskInterface $task The task.
	 * @param array<string, mixed> $subjects Subject contexts by object uuid.
	 *
	 * @return mixed The subject context, or null.
	 */
	private static function subjectIn(TaskInterface $task, array $subjects): mixed {
		$objectUuid = (string)$task->getObjectUuid();
		if ($objectUuid !== '' && array_key_exists($objectUuid, $subjects) === true) {
			return $subjects[$objectUuid];
		}

		return null;
	}//end subjectIn()

	/**
	 * The delivery state of an external task's ask.
	 *
	 * @param TaskInterface $task The external task.
	 *
	 * @return array<string, mixed> {state, channels, requestedAt, deliveredAt}.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-external-performer-type-is-portal-scoped-and-never-pooled
	 */
	public function deliveryState(TaskInterface $task): array {
		return $this->contexts->deliveryState(task: $task);
	}//end deliveryState()

	/**
	 * Subject context for a set of tasks, for readers outside this service
	 * (the portal seam lists a subject's tasks WITH their case context).
	 *
	 * @param array<int, TaskInterface> $tasks The tasks.
	 *
	 * @return array<string, array<string, mixed>> Context by object uuid.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-delivery-rides-the-portal-contribution-surface-and-nothing-else
	 */
	public function subjectContextsFor(array $tasks): array {
		return $this->contexts->contextsFor(tasks: $tasks);
	}//end subjectContextsFor()

	/**
	 * One task as an API row, with its subject context resolved.
	 *
	 * The single-task form of {@see inbox()}: the projections (notification
	 * payload, calendar VTODO) read the SAME row the inbox serves, so a
	 * display title or a derived overdue flag cannot differ between the
	 * inbox and the notification about it.
	 *
	 * @param TaskInterface $task The task.
	 * @param string|null   $caller The reader's uid; when given the row carries `can` (record-tasks-tab D-4).
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-truth-flows-one-way-and-the-one-path-back-is-a-gate
	 */
	#[\Override]
	public function enrich(TaskInterface $task, ?string $caller = null): array {
		$listing = new InboxListing(
			subjects: $this->contexts->contextsFor(tasks: [$task]),
			now: $this->rowFlags->now(),
			openBlockers: $this->rowFlags->openBlockers(tasks: [$task]),
			caller: $caller
		);

		return $this->row(task: $task, listing: $listing);
	}//end enrich()

	/**
	 * Synthesize a display title for a titleless task — on read, never persisted.
	 *
	 * A stored synthesized title would go stale the moment the subject is
	 * renamed, which is why the spec forbids persisting it.
	 *
	 * @param TaskInterface $task The task.
	 * @param array<string, mixed>|null $subject The subject context, when resolved.
	 *
	 * @return string A non-empty display title.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	public function displayTitle(TaskInterface $task, ?array $subject): string {
		$stored = trim((string)$task->getTitle());
		if ($stored !== '') {
			return $stored;
		}

		$action = trim((string)$task->getLastAction());
		if ($action === '') {
			$action = 'task';
		}

		$subjectName = self::subjectNameOf(task: $task, subject: $subject);
		if ($subjectName === '') {
			return ucfirst($action);
		}

		return sprintf('%s: %s', ucfirst($action), $subjectName);
	}//end displayTitle()

	/**
	 * The name a derived title gives the subject: its title, else the task's object uuid.
	 *
	 * @param TaskInterface             $task    The task.
	 * @param array<string, mixed>|null $subject The subject context, when one was read.
	 *
	 * @return string The name, or '' when neither is known.
	 */
	private static function subjectNameOf(TaskInterface $task, ?array $subject): string {
		$subjectName = trim((string)($subject['title'] ?? ''));
		if ($subjectName === '') {
			return trim((string)$task->getObjectUuid());
		}

		return $subjectName;
	}//end subjectNameOf()
}//end class
