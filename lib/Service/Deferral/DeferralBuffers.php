<?php

/**
 * The per-job-class buffers of deferred listener entries for one request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deferral
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deferral;

use OCA\OpenRegister\Service\CauseFrame;

/**
 * Holds the entries each job class has buffered, with the cause frame of each, the dedupe keys seen
 * and the chunk size at which the buffer is full.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class DeferralBuffers {

	/**
	 * Entry buffers keyed by job class.
	 *
	 * @var array<array-key, array{
	 *     entries: array<int, array<string, mixed>>,
	 *     causes: array<int, CauseFrame|null>,
	 *     dedupe: array<string, bool>,
	 *     chunkSize: int
	 * }>
	 */
	private array $buffers = [];

	/**
	 * Open a job class's buffer when it has none yet; an open buffer keeps its chunk size.
	 *
	 * @param string $jobClass  The job class.
	 * @param int    $chunkSize The number of entries at which it is full, at least 1.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function open(string $jobClass, int $chunkSize): void {
		if (isset($this->buffers[$jobClass]) === false) {
			$this->buffers[$jobClass] = [
				'entries' => [],
				'causes' => [],
				'dedupe' => [],
				'chunkSize' => max(1, $chunkSize),
			];
		}
	}//end open()

	/**
	 * Whether a dedupe key was already buffered for the job class since its last flush; remembers it when not.
	 *
	 * @param string      $jobClass  The job class.
	 * @param string|null $dedupeKey The key, or null for an entry that is never a duplicate.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function isDuplicate(string $jobClass, ?string $dedupeKey): bool {
		if ($dedupeKey === null) {
			return false;
		}

		if (isset($this->buffers[$jobClass]['dedupe'][$dedupeKey]) === true) {
			return true;
		}

		$this->buffers[$jobClass]['dedupe'][$dedupeKey] = true;
		return false;
	}//end isDuplicate()

	/**
	 * Buffer an entry with the cause frame it was deferred under.
	 *
	 * @param string               $jobClass The job class.
	 * @param array<string, mixed> $entry    The entry.
	 * @param CauseFrame|null      $cause    The cause frame, or null outside one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function add(string $jobClass, array $entry, ?CauseFrame $cause): void {
		$this->buffers[$jobClass]['entries'][] = $entry;
		$this->buffers[$jobClass]['causes'][]  = $cause;
	}//end add()

	/**
	 * Whether the job class's buffer holds its chunk size of entries.
	 *
	 * @param string $jobClass The job class.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function isFull(string $jobClass): bool {
		return count($this->buffers[$jobClass]['entries'] ?? []) >= ($this->buffers[$jobClass]['chunkSize'] ?? 1);
	}//end isFull()

	/**
	 * The job classes that have a buffer.
	 *
	 * @return array<int, array-key>
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function jobClasses(): array {
		return array_keys($this->buffers);
	}//end jobClasses()

	/**
	 * Take the job class's entries and their causes, leaving its buffer empty and its dedupe keys forgotten.
	 *
	 * @param string $jobClass The job class.
	 *
	 * @return array{entries: array<int, array<string, mixed>>, causes: array<int, CauseFrame|null>}
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function take(string $jobClass): array {
		$taken = ['entries' => ($this->buffers[$jobClass]['entries'] ?? []), 'causes' => ($this->buffers[$jobClass]['causes'] ?? [])];
		if ($taken['entries'] !== []) {
			$this->buffers[$jobClass]['entries'] = [];
			$this->buffers[$jobClass]['causes']  = [];
			$this->buffers[$jobClass]['dedupe']  = [];
		}

		return $taken;
	}//end take()
}//end class
