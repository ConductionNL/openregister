<?php

/**
 * Writes the audit trail to a file the organisation's own log platform takes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The second sink, never the second truth.
 *
 * An audit log that only exists inside one application is one nobody is
 * watching. A gemeente's security operations centre watches one platform, and
 * it reads files. So every entry is written to a structured file as well as to
 * the database, in a documented format, for something else to read.
 *
 * The database stays the trail and the hash chain stays over it (D-1). The file
 * carries the row id, so a line can be pointed back at the row it came from and
 * the chain remains the thing that proves the row was not altered. Nothing
 * reads the file back into the application.
 *
 * ⚠️ WHAT THE LINE DOES NOT CARRY, and why. Sealing is deferred to
 * `AuditSealJob`, so at the moment a row is shipped its `hash` is still null.
 * Shipping AFTER sealing would mean either holding entries for up to five
 * minutes, or reading them back out of the database a second time — and a sink
 * that lags the trail by five minutes is a sink that loses the last five
 * minutes of an incident. The line is therefore the row as written, and the
 * `sealed` field says plainly that the hash was not yet assigned rather than
 * implying the row has none.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
class AuditSink implements AuditSinkInterface, AuditSinkShipperInterface {
	/**
	 * The app the configuration belongs to.
	 *
	 * @var string
	 */
	private const APP = 'openregister';

	/**
	 * Where the file is written. Empty means no sink, which is the default and
	 * behaves exactly as the instance did before this change.
	 *
	 * @var string
	 */
	public const CONFIG_PATH = 'audit_sink_path';

	/**
	 * The format the file is written in.
	 *
	 * @var string
	 */
	public const CONFIG_FORMAT = 'audit_sink_format';

	/**
	 * How many times one line is attempted before the gap is recorded.
	 *
	 * @var string
	 */
	public const CONFIG_ATTEMPTS = 'audit_sink_attempts';

	/**
	 * Microseconds between attempts. 0 disables the pause.
	 *
	 * @var string
	 */
	public const CONFIG_RETRY_DELAY = 'audit_sink_retry_delay_usec';

	/**
	 * JSON Lines: one complete JSON object per line, newline terminated, no
	 * enclosing array. Every log shipper in use at a gemeente reads it, and it
	 * is appendable without rewriting what is already there, which a JSON
	 * document is not.
	 *
	 * @var string
	 */
	public const FORMAT_JSONL = 'jsonl';

	/**
	 * The formats this sink writes.
	 *
	 * @var string[]
	 */
	public const FORMATS = [self::FORMAT_JSONL];

	/**
	 * The version stamped on every line, so a reader can tell when the shape
	 * changed without guessing from the keys present.
	 *
	 * @var int
	 */
	public const LINE_VERSION = 1;

	/**
	 * Default attempts per line.
	 *
	 * @var int
	 */
	private const DEFAULT_ATTEMPTS = 3;

	/**
	 * Default pause between attempts, in microseconds.
	 *
	 * @var int
	 */
	private const DEFAULT_RETRY_DELAY = 5000;

	/**
	 * True while a failure is being recorded, so the entry that records a
	 * broken sink is not itself shipped into the same broken sink, forever.
	 *
	 * @var bool
	 */
	private bool $recordingFailure = false;

	/**
	 * How the sink records a gap on the trail itself.
	 *
	 * Injected as a callable rather than as the mapper, because the mapper is
	 * what CALLS this sink: taking it as a constructor dependency would be a
	 * cycle, and resolving it out of the container at call time hides the
	 * dependency from anybody reading the constructor.
	 *
	 * @var callable(AuditTrail, string): void|null
	 */
	private $failureRecorder = null;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig       $appConfig Where the sink is configured.
	 * @param AuditSinkStatus  $status    The sink's health.
	 * @param LoggerInterface  $logger    PSR-3 logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly AuditSinkStatus $status,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Where the sink writes, or null when none is configured.
	 *
	 * @return string|null The configured path.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function path(): ?string {
		try {
			$path = trim($this->appConfig->getValueString(self::APP, self::CONFIG_PATH, ''));
		} catch (Throwable $e) {
			return null;
		}

		if ($path === '') {
			return null;
		}

		return $path;
	}//end path()

	/**
	 * The format the sink writes in.
	 *
	 * An unrecognised format falls back to JSON Lines rather than refusing to
	 * ship. A typo in a format name must not be a reason the trail stops
	 * leaving the instance.
	 *
	 * @return string One of {@see AuditSink::FORMATS}.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function format(): string {
		try {
			$format = strtolower(trim($this->appConfig->getValueString(self::APP, self::CONFIG_FORMAT, '')));
		} catch (Throwable $e) {
			return self::FORMAT_JSONL;
		}

		if (in_array($format, self::FORMATS, true) === true) {
			return $format;
		}

		return self::FORMAT_JSONL;
	}//end format()

	/**
	 * Whether a sink is configured at all.
	 *
	 * @return bool True when the instance ships its trail.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function isConfigured(): bool {
		return $this->path() !== null;
	}//end isConfigured()

	/**
	 * The line one entry becomes.
	 *
	 * @param AuditTrail $entry The row to render.
	 *
	 * @return string The JSON Lines record, newline terminated.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function renderLine(AuditTrail $entry): string {
		$line = $entry->jsonSerialize();
		$line['v'] = self::LINE_VERSION;
		// The purpose column is outside jsonSerialize() because the canonical
		// form is frozen; the sink is not bound by that, and a SIEM asking
		// "which grondslag" should not have to dig into resultSummary.
		$line['purpose'] = $entry->getPurpose();
		// Says what it is rather than what it looks like: a null hash here
		// means "not sealed yet", not "this row has no hash".
		$line['sealed'] = ($entry->getHash() !== null && $entry->getHash() !== '');

		return json_encode($line, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . "\n";
	}//end renderLine()

	/**
	 * Ship one entry.
	 *
	 * @param AuditTrail $entry The row to ship.
	 *
	 * @return bool True when the line reached the file, false when a sink is
	 *              configured and it did not. True when no sink is configured,
	 *              because there was nothing to fail.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function ship(AuditTrail $entry): bool {
		$path = $this->path();
		if ($path === null) {
			return true;
		}

		$run = new SinkAppendRun(path: $path, line: $this->renderLine(entry: $entry));
		if ($this->append(run: $run) === true) {
			$this->status->recordSuccess();

			return true;
		}

		$this->onFailure(entry: $entry, error: (string)$run->error);

		return false;
	}//end ship()

	/**
	 * Ship a batch of entries.
	 *
	 * @param AuditTrail[] $entries The rows to ship.
	 *
	 * @return int How many entries did not reach the file.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function shipMany(array $entries): int {
		$failed = 0;
		foreach ($entries as $entry) {
			if ($entry instanceof AuditTrail === false) {
				continue;
			}

			if ($this->ship(entry: $entry) === false) {
				$failed++;
			}
		}

		return $failed;
	}//end shipMany()

	/**
	 * Append one line, retrying a transient failure.
	 *
	 * `LOCK_EX` is what makes the file append-only from this application's
	 * side under concurrency: two workers writing an audited act at the same
	 * instant interleave whole lines rather than halves of two.
	 *
	 * @param SinkAppendRun $run The file and line; its error is set to the last failure when every attempt failed.
	 *
	 * @return bool True when the line was written.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) The `@` is the point. An unwritable
	 *   sink must produce a recorded gap and a status an operator can read, never a PHP
	 *   warning in the middle of somebody's save. The error is not swallowed: it is read
	 *   back from error_get_last() and put on the status verbatim.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function append(SinkAppendRun $run): bool {
		$attempts = $this->attempts();
		$delay = $this->retryDelay();

		for ($attempt = 1; $attempt <= $attempts; $attempt++) {
			$written = @file_put_contents($run->path, $run->line, (FILE_APPEND | LOCK_EX));
			if (self::isWholeLine(written: $written, line: $run->line) === true) {
				return true;
			}

			$run->error = $this->describeFailure(run: $run, written: $written);

			if ($attempt < $attempts && $delay > 0) {
				usleep($delay);
			}
		}

		return false;
	}//end append()

	/**
	 * Whether a write put the whole line in the file.
	 *
	 * @param int|false $written What file_put_contents answered.
	 * @param string    $line    The line that was written.
	 *
	 * @return bool True when every byte of the line was written.
	 */
	private static function isWholeLine(int|false $written, string $line): bool {
		return $written !== false && $written === strlen($line);
	}//end isWholeLine()

	/**
	 * Say what went wrong, in the words the operator has to act on.
	 *
	 * A SHORT write is worse than no write: the file now holds half a record,
	 * and the next append makes it look like one malformed line. The two are
	 * told apart here because the remedy differs. A failed write needs the
	 * destination fixed; a short one needs the file truncated first.
	 *
	 * @param SinkAppendRun $run     The file and line that were being written.
	 * @param int|false     $written What file_put_contents returned.
	 *
	 * @return string The failure, for the status and the gap entry.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function describeFailure(SinkAppendRun $run, int|false $written): string {
		if ($written !== false) {
			return sprintf('short write to %s: %d of %d bytes', $run->path, $written, strlen($run->line));
		}

		$last = error_get_last();

		return sprintf('write to %s failed: %s', $run->path, ($last['message'] ?? 'unknown error'));
	}//end describeFailure()

	/**
	 * Record a gap: the entry that did not ship.
	 *
	 * Only the FIRST failure of a healthy sink gets its own entry. A broken
	 * sink fails on every audited act, and an entry per failure would double
	 * the size of the largest table this app has while the operator sleeps.
	 * The running count on the status carries the rest, so the gap's size is
	 * still knowable — and the entry is what makes it loud once.
	 *
	 * @param AuditTrail $entry The row that did not ship.
	 * @param string     $error What went wrong.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function onFailure(AuditTrail $entry, string $error): void {
		$this->logger->error(
			message: '[AuditSink] An audit entry did not reach the configured sink.',
			context: [
				'uuid' => $entry->getUuid(),
				'error' => $error,
			]
		);

		if ($this->recordingFailure === true) {
			return;
		}

		$this->recordFailureOnTrail(entry: $entry, error: $error);
	}//end onFailure()

	/**
	 * Count the failure and, on the first of a gap, hand it to the trail recorder; never re-entered, never thrown.
	 *
	 * @param AuditTrail $entry The entry that did not ship.
	 * @param string     $error Why.
	 *
	 * @return void
	 */
	private function recordFailureOnTrail(AuditTrail $entry, string $error): void {
		$this->recordingFailure = true;

		try {
			$first = $this->status->recordFailure(error: $error);
			if ($first === true && $this->failureRecorder !== null) {
				($this->failureRecorder)($entry, $error);
			}
		} catch (Throwable $e) {
			$this->logUnrecordedFailure(error: $e);
		} finally {
			$this->recordingFailure = false;
		}
	}//end recordFailureOnTrail()

	/**
	 * Log that a sink failure could not be recorded on the trail.
	 *
	 * @param Throwable $error Why the recording failed.
	 *
	 * @return void
	 */
	private function logUnrecordedFailure(Throwable $error): void {
		$this->logger->error(
			message: '[AuditSink] The sink failure could not be recorded on the trail.',
			context: ['error' => $error->getMessage()]
		);
	}//end logUnrecordedFailure()

	/**
	 * Tell the sink how to record a gap on the trail.
	 *
	 * @param callable $recorder Receives the unshipped entry and the error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function setFailureRecorder(callable $recorder): void {
		$this->failureRecorder = $recorder;
	}//end setFailureRecorder()

	/**
	 * How many attempts one line gets.
	 *
	 * @return int At least one.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function attempts(): int {
		try {
			$attempts = $this->appConfig->getValueInt(self::APP, self::CONFIG_ATTEMPTS, self::DEFAULT_ATTEMPTS);
		} catch (Throwable $e) {
			return self::DEFAULT_ATTEMPTS;
		}

		return max(1, $attempts);
	}//end attempts()

	/**
	 * The pause between attempts.
	 *
	 * @return int Microseconds, never negative.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function retryDelay(): int {
		try {
			$delay = $this->appConfig->getValueInt(self::APP, self::CONFIG_RETRY_DELAY, self::DEFAULT_RETRY_DELAY);
		} catch (Throwable $e) {
			return self::DEFAULT_RETRY_DELAY;
		}

		return max(0, $delay);
	}//end retryDelay()
}//end class
