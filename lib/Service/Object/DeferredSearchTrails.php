<?php

/**
 * DeferredSearchTrails
 *
 * The search-trail side of SearchQueryHandler: buffers each search's trail
 * in-request, writes the buffer after the response, and reads the recording
 * mode from the retention settings once per request. Split out of
 * SearchQueryHandler, which keeps its public trail methods as the entry points.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/search-trail-recording/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use Exception;
use OCA\OpenRegister\Service\SearchMeasurement;

/**
 * Records search trails, best-effort and off the hot search path.
 *
 * @spec openspec/specs/search-trail-recording/spec.md
 */
class DeferredSearchTrails {
	/**
	 * Memoized effective search-trail recording mode for this request.
	 *
	 * The recording mode is read from settings once per request instead of
	 * twice per search (getEffectiveRecordingMode() + the enabled check in
	 * record()). Null until the first read. Long-running processes
	 * (CLI) keep the first value for their lifetime, which is acceptable
	 * for a best-effort analytics trail.
	 *
	 * @var string|null
	 */
	private ?string $recordingModeMemo = null;

	/**
	 * In-request buffer of search-trail entries pending persistence.
	 *
	 * Entries accumulate during the request and are flushed after the
	 * response by a shutdown function (mirrors ProcessingLogService's
	 * buffered emission), keeping the INSERT off the hot search path.
	 * The trail is best-effort: losing buffered rows on a fatal is
	 * acceptable.
	 *
	 * @var array<int, array{query: array, measured: SearchMeasurement}>
	 */
	private array $searchTrailBuffer = [];

	/**
	 * Whether the shutdown flush for the trail buffer is registered.
	 *
	 * @var boolean
	 */
	private bool $trailFlushRegistered = false;

	/**
	 * Constructor.
	 *
	 * @param SearchTrailServices $trail The settings, trail recorder and logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SearchTrailServices $trail,
	) {
	}//end __construct()

	/**
	 * Buffer a search trail entry for deferred persistence
	 *
	 * Records a search trail entry if search trails are enabled in settings.
	 * The entry is buffered in-request and persisted after the response by a
	 * shutdown function (see flush()), so the trail INSERT never
	 * adds latency to the search itself. The trail is best-effort by
	 * contract: buffered rows lost on a fatal are acceptable.
	 *
	 * @param array<string, mixed> $query    Search query array.
	 * @param SearchMeasurement    $measured The result count, total, execution time (ms) and execution type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/search-trail-recording/spec.md
	 */
	public function record(array $query, SearchMeasurement $measured): void {
		// Only record when trails are enabled. Reuses the memoized recording
		// mode so the settings are read at most once per request instead of a
		// second time here.
		if ($this->effectiveMode() === 'none') {
			return;
		}

		$this->searchTrailBuffer[] = ['query' => $query, 'measured' => $measured];

		$this->deferTrailFlush();
	}//end record()

	/**
	 * Register the deferred flush once per request.
	 *
	 * It runs after the response has been generated, so the write cost is off
	 * the hot path. The callback is a closure because a string method name is
	 * invisible to every static tool: renaming the flush would stop the trails
	 * with no error anywhere.
	 *
	 * @return void
	 */
	private function deferTrailFlush(): void {
		if ($this->trailFlushRegistered === true) {
			return;
		}

		$this->trailFlushRegistered = true;
		register_shutdown_function(
			function (): void {
				$this->flush();
			}
		);
	}//end deferTrailFlush()

	/**
	 * Flush buffered search-trail entries to storage
	 *
	 * Runs as a shutdown function after the response, and may be called
	 * directly (tests, CLI) to force persistence. Fail-soft per entry: a
	 * failed insert is logged and dropped — the trail is best-effort and
	 * must never surface an error to the request.
	 *
	 * @return int Number of entries persisted.
	 *
	 * @spec openspec/specs/search-trail-recording/spec.md
	 */
	public function flush(): int {
		$entries = $this->searchTrailBuffer;

		// Clear the buffer up front so re-entrant calls never double-write.
		$this->searchTrailBuffer = [];

		return count(array_filter($entries, fn (array $entry): bool => $this->persistedTrail(entry: $entry)));
	}//end flush()

	/**
	 * Write one buffered trail, never failing: the trail is best-effort.
	 *
	 * The mapper extracts the search term from query['_search'] into the
	 * search_term column that the popular-terms stats aggregate.
	 *
	 * @param array<string, mixed> $entry The buffered trail.
	 *
	 * @return bool Whether it was written.
	 */
	private function persistedTrail(array $entry): bool {
		try {
			$this->trail->searchTrailService->createSearchTrail(
				query: $entry['query'],
				measured: $entry['measured']
			);
			return true;
		} catch (\Throwable $e) {
			$this->warn(message: '[SearchQueryHandler] Failed to record search trail', failure: $e);
			return false;
		}
	}//end persistedTrail()

	/**
	 * Log a failure the search carries on from.
	 *
	 * @param string     $message The log message.
	 * @param \Throwable $failure What went wrong.
	 *
	 * @return void
	 */
	private function warn(string $message, \Throwable $failure): void {
		$this->trail->logger->warning(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $failure->getMessage(),
			]
		);
	}//end warn()

	/**
	 * Resolve the effective search-trail recording mode.
	 *
	 * Returns 'none' when search trails are disabled (master switch /
	 * back-compat), otherwise the configured `searchTrailRecordingMode`
	 * ('all', '_search', or 'none'; default '_search'). Falls back to
	 * '_search' if settings cannot be read. The resolved mode is memoized
	 * per request so repeated calls (mode gate + record) read the
	 * settings once.
	 *
	 * @return string One of 'all', '_search', 'none'.
	 *
	 * @spec openspec/specs/search-trail-recording/spec.md
	 */
	public function effectiveMode(): string {
		if ($this->recordingModeMemo !== null) {
			return $this->recordingModeMemo;
		}

		$this->recordingModeMemo = $this->resolveRecordingMode();

		return $this->recordingModeMemo;
	}//end effectiveMode()

	/**
	 * Read the recording mode from settings (uncached).
	 *
	 * @return string One of 'all', '_search', 'none'.
	 */
	private function resolveRecordingMode(): string {
		try {
			return $this->recordingModeIn(settings: $this->trail->settingsService->getRetentionSettingsOnly());
		} catch (Exception $e) {
			$this->warn(message: '[SearchQueryHandler] Failed to read recording mode, defaulting to _search', failure: $e);
			return '_search';
		}
	}//end resolveRecordingMode()

	/**
	 * The recording mode the retention settings name.
	 *
	 * @param array<string, mixed> $settings The retention settings.
	 *
	 * @return string `all`, `_search` or `none`.
	 */
	private function recordingModeIn(array $settings): string {
		if (($settings['searchTrailsEnabled'] ?? true) === false) {
			return 'none';
		}

		$mode = ($settings['searchTrailRecordingMode'] ?? '_search');
		if (in_array($mode, ['all', '_search', 'none'], true) === true) {
			return $mode;
		}

		return '_search';
	}//end recordingModeIn()
}//end class
