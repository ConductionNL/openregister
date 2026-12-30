<?php

/**
 * OpenRegister Example Set Run Record
 *
 * The pure shaping of an example-set run record: reading it from its stored
 * form, marking it running, done, failed or closed, and the view of it a
 * caller may see.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * Shapes a run record; it writes nothing, and reads nothing but the process's
 * own memory figures when a run is closed.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetRunRecord {
	/**
	 * A run record marked done.
	 *
	 * @param array<string, mixed> $run    The running record.
	 * @param array<string, mixed> $result What the installer or remover reported.
	 * @param bool                 $ok     Whether the run did everything it set out to.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function finished(array $run, array $result, bool $ok): array {
		$run['state']  = 'done';
		$run['ok']     = $ok;
		$run['result'] = $result;
		return $run;
	}//end finished()

	/**
	 * A stored run record, or null when nothing usable is stored.
	 *
	 * @param string $raw The stored JSON, '' when there is none.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function parsed(string $raw): ?array {
		if ($raw === '') {
			return null;
		}

		$run = json_decode($raw, true);
		if (is_array($run) === false) {
			return null;
		}

		return $run;
	}//end parsed()

	/**
	 * A queued run record marked running, without its sealed run password.
	 *
	 * @param array<string, mixed> $run The queued record.
	 * @param int                  $now The time it starts.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function running(array $run, int $now): array {
		unset($run['password']);
		$run['state']     = 'running';
		$run['startedAt'] = $now;
		return $run;
	}//end running()

	/**
	 * An install run marked done; it is ok only without refusals and when the installer says so.
	 *
	 * @param array<string, mixed> $run    The running record.
	 * @param array<string, mixed> $result What the installer reported.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function installed(array $run, array $result): array {
		$ok = ($result['refusals'] === [] && ($result['ok'] ?? false) === true);
		return $this->finished(run: $run, result: $result, ok: $ok);
	}//end installed()

	/**
	 * A run record marked failed with the reason it stopped.
	 *
	 * @param array<string, mixed> $run     The running record.
	 * @param string               $message Why it failed.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function failed(array $run, string $message): array {
		$run['state']   = 'failed';
		$run['ok']      = false;
		$run['message'] = $message;
		return $run;
	}//end failed()

	/**
	 * A run record closed: when it finished and what it cost, so an operator can compare it with the cron memory_limit.
	 *
	 * @param array<string, mixed> $run The finished or failed record.
	 * @param int                  $now The time it finished.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-a-finished-run-records-the-memory-it-used
	 */
	public function closed(array $run, int $now): array {
		$run['finishedAt']  = $now;
		$run['peakMemory']  = memory_get_peak_usage(true);
		$run['memoryLimit'] = (string) ini_get('memory_limit');
		return $run;
	}//end closed()

	/**
	 * A run as a caller sees it: never the sealed passwords.
	 *
	 * @param array<string, mixed>|null $run The stored run.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function forCaller(?array $run): ?array {
		if ($run === null) {
			return null;
		}

		$run['passwordsWaiting'] = isset($run['passwords']);
		unset($run['passwords'], $run['password']);
		return $run;
	}//end forCaller()
}//end class
