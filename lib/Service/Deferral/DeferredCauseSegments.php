<?php

/**
 * OpenRegister deferred cause segments
 *
 * Reads the cause of the write being made and splits buffered entries into
 * consecutive runs that share one cause.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deferral
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deferral;

use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\WriteCause;

/**
 * The causes of deferred entries.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
final class DeferredCauseSegments {

	/**
	 * The cause of the write being made now, or null when it is a person's.
	 *
	 * @return CauseFrame|null The cause and its run.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public static function now(): ?CauseFrame {
		$current = (new WriteCause())->current();
		if ($current['cause'] === WriteCause::PERSON) {
			return null;
		}

		return new CauseFrame(cause: $current['cause'], run: $current['run']);
	}//end now()

	/**
	 * The entries split into consecutive runs that share one cause, in order.
	 *
	 * A job carries one cause, so entries deferred under different causes go
	 * out in different jobs. Only consecutive entries are joined, which keeps
	 * the order the entries were deferred in.
	 *
	 * @param array<int, array<string, mixed>> $entries The buffered entries.
	 * @param array<int, CauseFrame|null>      $causes  The cause of each entry, by position.
	 *
	 * @return array<int, array{cause: CauseFrame|null, entries: array<int, array<string, mixed>>}> The segments.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public static function split(array $entries, array $causes): array {
		$segments = [];
		$last = -1;
		foreach (array_values($entries) as $position => $entry) {
			$cause = ($causes[$position] ?? null);
			if ($last >= 0 && self::sameCause(first: $segments[$last]['cause'], second: $cause) === true) {
				$segments[$last]['entries'][] = $entry;
				continue;
			}

			$segments[] = ['cause' => $cause, 'entries' => [$entry]];
			$last++;
		}

		return $segments;
	}//end split()

	/**
	 * Whether two captured causes are the same cause of the same run.
	 *
	 * @param CauseFrame|null $first  One cause.
	 * @param CauseFrame|null $second The other.
	 *
	 * @return bool
	 */
	private static function sameCause(CauseFrame|null $first, CauseFrame|null $second): bool {
		if ($first === null || $second === null) {
			return $first === $second;
		}

		return $first->cause === $second->cause && $first->run === $second->run;
	}//end sameCause()
}//end class
