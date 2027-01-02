<?php

/**
 * SeedReport: what one run of the seed directory did, per file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Configuration\SeedOutcomeInterface;

/**
 * The report of one seed run: the digest, the moment, and per file the counts
 * of imported, skipped and failed registers, schemas and objects, with every
 * failure named.
 *
 * The counts come from the import's RESULT, never from what the file held: an
 * entity the importer dropped without a word is not in the result and so is
 * never counted as imported.
 *
 * `imported` counts what the import wrote or found current, `skipped` what it
 * left alone as unchanged, `failed` what it refused. A run is `success` only
 * when nothing failed, `failed` when something failed and nothing imported,
 * and `partial` otherwise; it is never reported as success with a failure in it.
 *
 * STATUS_SUCCESS ("nothing failed") is inherited from SeedOutcomeInterface.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class SeedReport implements SeedOutcomeInterface {

	/**
	 * Something failed and something else imported.
	 */
	public const STATUS_PARTIAL = 'partial';

	/**
	 * Something failed and nothing imported, or the directory itself could not be read.
	 */
	public const STATUS_FAILED = 'failed';

	/**
	 * The seed directory as configured.
	 *
	 * @var string
	 */
	public readonly string $directory;

	/**
	 * The SHA-256 over the directory's file names and contents ('' when it could not be read).
	 *
	 * @var string
	 */
	public readonly string $digest;

	/**
	 * When the run happened, ISO 8601.
	 *
	 * @var string
	 */
	public readonly string $moment;

	/**
	 * Build a report.
	 *
	 * @param SeedRun                    $run      The directory, digest and moment of the run.
	 * @param list<array<string, mixed>> $files    One entry per file, from {@see SeedFileEntry}.
	 * @param list<string>               $problems What kept the whole directory from being read.
	 */
	public function __construct(
		SeedRun $run,
		public readonly array $files,
		public readonly array $problems = [],
	) {
		$this->directory = $run->directory;
		$this->digest    = $run->digest;
		$this->moment    = $run->moment;
	}//end __construct()

	/**
	 * The run's status: success, partial or failed.
	 *
	 * @return string One of the STATUS_ constants.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function status(): string {
		if ($this->problems !== []) {
			return self::STATUS_FAILED;
		}

		if ($this->total(column: 'failed') + $this->fileFailures() === 0) {
			return self::STATUS_SUCCESS;
		}

		if ($this->total(column: 'imported') === 0) {
			return self::STATUS_FAILED;
		}

		return self::STATUS_PARTIAL;
	}//end status()

	/**
	 * Every failure of the run, in file order.
	 *
	 * @return list<array{file: string, entity: string, slug: string, reason: string}>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function failures(): array {
		$failures = [];
		foreach ($this->files as $file) {
			foreach (($file['failures'] ?? []) as $failure) {
				$failures[] = $failure;
			}
		}

		return $failures;
	}//end failures()

	/**
	 * One count summed over every file and kind.
	 *
	 * @param string $column `imported`, `skipped` or `failed`.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function total(string $column): int {
		$total = 0;
		foreach ($this->files as $file) {
			foreach (SeedFileEntry::KINDS as $kind) {
				$total += (int)($file['counts'][$kind][$column] ?? 0);
			}
		}

		return $total;
	}//end total()

	/**
	 * The report as stored, returned by the API and printed.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function toArray(): array {
		return [
			'status'    => $this->status(),
			'directory' => $this->directory,
			'digest'    => $this->digest,
			'moment'    => $this->moment,
			'problems'  => $this->problems,
			'totals'    => [
				'imported' => $this->total(column: 'imported'),
				'skipped'  => $this->total(column: 'skipped'),
				'failed'   => $this->total(column: 'failed') + $this->fileFailures(),
			],
			'files'     => $this->files,
		];
	}//end toArray()

	/**
	 * One line saying what the run did, for the log and the console.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function summary(): string {
		$line = sprintf(
			'Seed %s: %d file(s), %d imported, %d skipped, %d failure(s)',
			$this->status(),
			count($this->files),
			$this->total(column: 'imported'),
			$this->total(column: 'skipped'),
			count($this->failures())
		);

		if ($this->problems !== []) {
			$line .= ': ' . implode('; ', $this->problems);
		}

		return $line;
	}//end summary()

	/**
	 * The failures of whole files: refused, unreadable or failing as a whole.
	 *
	 * They carry no register, schema or object count, so the failed total adds
	 * them to the counted ones.
	 *
	 * @return int
	 */
	private function fileFailures(): int {
		$files = 0;
		foreach ($this->failures() as $failure) {
			if ($failure['entity'] === 'file') {
				$files++;
			}
		}

		return $files;
	}//end fileFailures()
}//end class
