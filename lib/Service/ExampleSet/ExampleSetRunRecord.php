<?php

/**
 * OpenRegister Example Set Run Record
 *
 * The pure shaping of an example-set run record: marking it done with what the
 * installer or remover reported, and the view of it a caller may see.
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
 * Shapes a run record; it reads and writes nothing.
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
