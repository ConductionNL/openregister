<?php

/**
 * OpenRegister FlowTaskEntries
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\Search\SearchResultEntry;

/**
 * One flow task search result: the title, `{state} · due {date} · {subject}` and where it opens.
 *
 * Split out of FlowTasksProvider (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-a-flow-task-search-result-names-the-task-and-opens-it
 */
final class FlowTaskEntries {
	/**
	 * Constructor.
	 *
	 * @param IL10N              $l10n          Translations.
	 * @param IDateTimeFormatter $dateFormatter The due date in the user's format.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IDateTimeFormatter $dateFormatter,
	) {
	}//end __construct()

	/**
	 * The heading Nextcloud search shows above these results.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	public function heading(): string {
		return $this->l10n->t('Tasks');
	}//end heading()

	/**
	 * One result: the title, `{state} · due {date} · {subject}` and the task page.
	 *
	 * @param array<string, mixed> $row  An inbox row.
	 * @param string               $link Where the result opens.
	 *
	 * @return SearchResultEntry
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-a-flow-task-search-result-names-the-task-and-opens-it
	 */
	public function entry(array $row, string $link): SearchResultEntry {
		$uuid  = (string) ($row['uuid'] ?? '');
		$title = (string) ($row['displayTitle'] ?? ($row['title'] ?? ''));

		$entry = new SearchResultEntry(
			'',
			$title,
			$this->subline(row: $row),
			$link,
			'icon-checkmark'
		);
		$entry->addAttribute('uuid', $uuid);

		return $entry;
	}//end entry()

	/**
	 * `{state} · due {date} · {subject title}` (design D-4); overdue says so in the state word.
	 *
	 * @param array<string, mixed> $row An inbox row.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-a-flow-task-search-result-names-the-task-and-opens-it
	 */
	private function subline(array $row): string {
		$parts = [$this->stateWord(row: $row)];

		$due = strtotime((string) ($row['dueAt'] ?? ''));
		if ($due !== false) {
			$parts[] = $this->l10n->t('due %s', [$this->dateFormatter->formatDate($due)]);
		}

		$subject = $row['subject'] ?? null;
		if (is_array($subject) === true && trim((string) ($subject['title'] ?? '')) !== '') {
			$parts[] = trim((string) $subject['title']);
		}

		return implode(' · ', array_filter($parts));
	}//end subline()

	/**
	 * The state as people read it.
	 *
	 * @param array<string, mixed> $row An inbox row.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-a-flow-task-search-result-names-the-task-and-opens-it
	 */
	private function stateWord(array $row): string {
		if (($row['overdue'] ?? false) === true) {
			return $this->l10n->t('Overdue');
		}

		return match ((string) ($row['state'] ?? '')) {
			'available', 'enabled' => $this->l10n->t('Open'),
			'active' => $this->l10n->t('In progress'),
			'completed' => $this->l10n->t('Done'),
			'terminated' => $this->l10n->t('Stopped'),
			'disabled' => $this->l10n->t('Skipped'),
			default => (string) ($row['state'] ?? ''),
		};
	}//end stateWord()
}//end class
