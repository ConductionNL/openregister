<?php

/**
 * OpenRegister support log service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BugReport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BugReport;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IUserManager;

/**
 * Selects the log lines a bug report may carry and redacts them.
 *
 * A line is kept when its request id is one of the query's ids (if any were
 * given) and its time falls in the query's window (if one applies). Each line
 * returns only time, level, app, request id and the redacted message, truncated
 * to 500 characters. The raw entry, its user, URL, remote address, user agent
 * and exception are never returned.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
class SupportLogService {

	public const MAX_MESSAGE_LENGTH = 500;

	/**
	 * Constructor.
	 *
	 * @param NextcloudLogReader $reader      Reads the newest log entries
	 * @param LogMessageRedactor $redactor    Redacts one message
	 * @param IUserManager       $userManager Resolves display names to redact
	 * @param IConfig            $config      Holds the data directory
	 * @param ITimeFactory       $timeFactory The clock for the time window
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function __construct(
		private readonly NextcloudLogReader $reader,
		private readonly LogMessageRedactor $redactor,
		private readonly IUserManager $userManager,
		private readonly IConfig $config,
		private readonly ITimeFactory $timeFactory,
	) {
	}//end __construct()

	/**
	 * The redacted lines matching a query, newest first.
	 *
	 * @param LogQuery $query        The validated query
	 * @param string   $requesterUid The uid of the admin asking; redacted from every line
	 *
	 * @return list<array{time: string, level: int, app: string, message: string, reqId: string}>
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function lines(LogQuery $query, string $requesterUid): array {
		$since   = $this->windowStart(query: $query);
		$matches = array_filter(
			$this->reader->newestEntries(),
			fn (array $entry): bool => $this->matches(entry: $entry, query: $query) && $this->isAfter(entry: $entry, since: $since)
		);
		$base    = new RedactionTerms(
			names: $this->userNames(uid: $requesterUid),
			dataDirectory: $this->config->getSystemValueString('datadirectory', '')
		);

		return array_map(
			fn (array $entry): array => $this->line(entry: $entry, terms: $this->termsFor(entry: $entry, base: $base)),
			array_slice(array_values($matches), 0, $query->limit)
		);
	}//end lines()

	/**
	 * The epoch second the time window starts at, or null without a window.
	 *
	 * @param LogQuery $query The query
	 *
	 * @return int|null The start
	 */
	private function windowStart(LogQuery $query): ?int {
		if ($query->minutes === null) {
			return null;
		}

		return $this->timeFactory->getTime() - ($query->minutes * 60);
	}//end windowStart()

	/**
	 * Whether an entry carries one of the query's request ids, or the query names none.
	 *
	 * @param array<string, mixed> $entry The log entry
	 * @param LogQuery             $query The query
	 *
	 * @return bool True when kept
	 */
	private function matches(array $entry, LogQuery $query): bool {
		return $query->requestIds === [] || in_array((string)($entry['reqId'] ?? ''), $query->requestIds, true);
	}//end matches()

	/**
	 * Whether an entry was logged at or after a moment; an unreadable time fails a window.
	 *
	 * @param array<string, mixed> $entry The log entry
	 * @param int|null             $since The window start, null for no window
	 *
	 * @return bool True when kept
	 */
	private function isAfter(array $entry, ?int $since): bool {
		if ($since === null) {
			return true;
		}

		$time = strtotime((string)($entry['time'] ?? ''));

		return $time !== false && $time >= $since;
	}//end isAfter()

	/**
	 * The uid and display name of a user, as redaction names.
	 *
	 * @param string $uid The uid, '' for none
	 *
	 * @return list<string> The names
	 */
	private function userNames(string $uid): array {
		if ($uid === '' || $uid === '--') {
			return [];
		}

		return array_values(array_filter([$uid, (string)$this->userManager->getDisplayName($uid)]));
	}//end userNames()

	/**
	 * The redaction terms for one entry: the requester's names plus the entry user's names.
	 *
	 * @param array<string, mixed> $entry The log entry
	 * @param RedactionTerms       $base  The requester's names and the data directory
	 *
	 * @return RedactionTerms The terms
	 */
	private function termsFor(array $entry, RedactionTerms $base): RedactionTerms {
		$names = array_merge($base->names, $this->userNames(uid: (string)($entry['user'] ?? '')));

		return new RedactionTerms(names: $names, dataDirectory: $base->dataDirectory);
	}//end termsFor()

	/**
	 * The returned shape of one entry.
	 *
	 * @param array<string, mixed> $entry The log entry
	 * @param RedactionTerms       $terms The redaction terms
	 *
	 * @return array{time: string, level: int, app: string, message: string, reqId: string}
	 */
	private function line(array $entry, RedactionTerms $terms): array {
		$message = $entry['message'] ?? '';
		if (is_string($message) === false) {
			$message = '';
		}

		return [
			'time'    => (string)($entry['time'] ?? ''),
			'level'   => (int)($entry['level'] ?? 0),
			'app'     => (string)($entry['app'] ?? ''),
			'message' => mb_substr($this->redactor->redact(message: $message, terms: $terms), 0, self::MAX_MESSAGE_LENGTH),
			'reqId'   => (string)($entry['reqId'] ?? ''),
		];
	}//end line()
}//end class
