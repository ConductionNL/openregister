<?php

/**
 * One sub-step of a flow step: a page read, a batch written, a call made.
 *
 * A step's log entry says what the node received and returned. A node that
 * does its work in parts (a source read page by page, a loop pass by pass)
 * reports each part as a sub-step, so a run shows every part with its own
 * status, counts, error and duration instead of one opaque total.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A named part of a step, timed from construction until it is finished.
 */
final class FlowSubStep {

	public const STATUS_COMPLETED = 'completed';

	public const STATUS_FAILED = 'failed';

	public const STATUS_SKIPPED = 'skipped';

	/**
	 * The most characters a name keeps.
	 */
	public const MAX_NAME_LENGTH = 200;

	/**
	 * The most characters an error keeps.
	 */
	public const MAX_ERROR_LENGTH = 500;

	/**
	 * The most keys an input, output or counts summary keeps.
	 */
	public const MAX_SUMMARY_KEYS = 20;

	/**
	 * The most characters one summary value keeps.
	 */
	public const MAX_VALUE_LENGTH = 200;

	/**
	 * What replaces the end of a value cut at its limit.
	 */
	public const TRUNCATION_MARKER = '… [truncated]';

	/**
	 * When the sub-step started, in seconds since the epoch.
	 *
	 * @var float
	 */
	private float $startedAt;

	/**
	 * How long the sub-step took, once finished.
	 *
	 * @var integer|null
	 */
	private ?int $durationMs = null;

	/**
	 * The status.
	 *
	 * @var string
	 */
	private string $status = self::STATUS_COMPLETED;

	/**
	 * What the sub-step worked on.
	 *
	 * @var array<string, mixed>
	 */
	private array $input = [];

	/**
	 * What the sub-step produced.
	 *
	 * @var array<string, mixed>
	 */
	private array $output = [];

	/**
	 * Named counts.
	 *
	 * @var array<string, int>
	 */
	private array $counts = [];

	/**
	 * Why the sub-step failed or was skipped.
	 *
	 * @var string|null
	 */
	private ?string $error = null;

	/**
	 * Start a sub-step now.
	 *
	 * @param string $name What this part is, in plain words ("Page 3").
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
	 */
	public function __construct(public readonly string $name) {
		$this->startedAt = microtime(true);
	}//end __construct()

	/**
	 * Record what the sub-step worked on: an endpoint, a cursor, a page number.
	 *
	 * @param array<string, mixed> $input The input summary.
	 *
	 * @return self The sub-step.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
	 */
	public function input(array $input): self {
		$this->input = $input;

		return $this;
	}//end input()

	/**
	 * Record what the sub-step produced.
	 *
	 * @param array<string, mixed> $output The output summary.
	 *
	 * @return self The sub-step.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
	 */
	public function output(array $output): self {
		$this->output = $output;

		return $this;
	}//end output()

	/**
	 * Set one named count, such as `objects` or `items`.
	 *
	 * @param string $key   The count's name.
	 * @param int    $value The count.
	 *
	 * @return self The sub-step.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
	 */
	public function count(string $key, int $value): self {
		$this->counts[$key] = $value;

		return $this;
	}//end count()

	/**
	 * Finish the sub-step as completed.
	 *
	 * @return self The sub-step.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
	 */
	public function succeeded(): self {
		return $this->finish(status: self::STATUS_COMPLETED, error: null);
	}//end succeeded()

	/**
	 * Finish the sub-step as failed.
	 *
	 * @param string $error What went wrong.
	 *
	 * @return self The sub-step.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
	 */
	public function failed(string $error): self {
		return $this->finish(status: self::STATUS_FAILED, error: $error);
	}//end failed()

	/**
	 * Finish the sub-step as skipped.
	 *
	 * @param string|null $reason Why it was skipped.
	 *
	 * @return self The sub-step.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
	 */
	public function skipped(?string $reason=null): self {
		return $this->finish(status: self::STATUS_SKIPPED, error: $reason);
	}//end skipped()

	/**
	 * Whether the sub-step failed.
	 *
	 * @return bool True when it failed.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-sub-steps-of-a-step-are-bounded-req-frsp-002
	 */
	public function isFailed(): bool {
		return $this->status === self::STATUS_FAILED;
	}//end isFailed()

	/**
	 * The sub-step as it is stored in the run log, every part bounded.
	 *
	 * A sub-step that was never finished is stored with the time it has run so far.
	 *
	 * @return array<string, mixed> The log form.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
	 */
	public function toArray(): array {
		$entry = [
			'name' => self::bounded(value: $this->name, limit: self::MAX_NAME_LENGTH),
			'status' => $this->status,
			'startedAt' => $this->moment(),
			'durationMs' => ($this->durationMs ?? $this->elapsedMs()),
		];

		return $entry + $this->details();
	}//end toArray()

	/**
	 * The parts of the log form that are only stored when the sub-step recorded them.
	 *
	 * @return array<string, mixed> The input, output, counts and error that are set, in that order.
	 */
	private function details(): array {
		$details = array_filter(
			[
				'input' => self::summary(values: $this->input),
				'output' => self::summary(values: $this->output),
				'counts' => array_slice($this->counts, 0, self::MAX_SUMMARY_KEYS, true),
			],
			static fn (array $part): bool => $part !== []
		);

		if ($this->error !== null) {
			$details['error'] = self::bounded(value: $this->error, limit: self::MAX_ERROR_LENGTH);
		}

		return $details;
	}//end details()

	/**
	 * Set the final status and stop the clock.
	 *
	 * @param string      $status The status.
	 * @param string|null $error  The error or reason.
	 *
	 * @return self The sub-step.
	 */
	private function finish(string $status, ?string $error): self {
		$this->status = $status;
		$this->error = $error;
		$this->durationMs = $this->elapsedMs();

		return $this;
	}//end finish()

	/**
	 * Milliseconds since the sub-step started.
	 *
	 * @return integer The duration.
	 */
	private function elapsedMs(): int {
		return (int)round((microtime(true) - $this->startedAt) * 1000.0);
	}//end elapsedMs()

	/**
	 * The start as ISO 8601 with milliseconds, UTC.
	 *
	 * @return string The moment.
	 */
	private function moment(): string {
		$moment = DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $this->startedAt), new DateTimeZone('UTC'));
		if ($moment === false) {
			return gmdate('Y-m-d\TH:i:s+00:00', (int)$this->startedAt);
		}

		return $moment->format('Y-m-d\TH:i:s.vP');
	}//end moment()

	/**
	 * A summary bounded in keys and value length; a nested value is kept as cut JSON.
	 *
	 * @param array<string, mixed> $values The summary.
	 *
	 * @return array<string, mixed> The bounded summary.
	 */
	private static function summary(array $values): array {
		$bounded = [];
		foreach (array_slice($values, 0, self::MAX_SUMMARY_KEYS, true) as $key => $value) {
			$bounded[$key] = self::boundedValue(value: $value);
		}

		return $bounded;
	}//end summary()

	/**
	 * One summary value: scalars and null as they are, strings cut, anything else as cut JSON.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The bounded value.
	 */
	private static function boundedValue(mixed $value): mixed {
		if ($value === null || (is_scalar($value) === true && is_string($value) === false)) {
			return $value;
		}

		if (is_string($value) === false) {
			$value = (string)json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
		}

		return self::bounded(value: $value, limit: self::MAX_VALUE_LENGTH);
	}//end boundedValue()

	/**
	 * A string cut to the limit, marker included, when it is longer.
	 *
	 * @param string $value The string.
	 * @param int    $limit The most characters kept.
	 *
	 * @return string The bounded string.
	 */
	private static function bounded(string $value, int $limit): string {
		if (mb_strlen($value) <= $limit) {
			return $value;
		}

		return mb_substr($value, 0, ($limit - mb_strlen(self::TRUNCATION_MARKER))) . self::TRUNCATION_MARKER;
	}//end bounded()
}//end class
