<?php

/**
 * Who changed a diverged part of an app-shipped schema, and when (REQ-LCA-002).
 *
 * Every schema edit is on the audit trail with the paths it touched, who and
 * when (EntityEditAuditor, history-schema-and-settings-edits-audited). This
 * reads those edits through the Kernel contract SchemaEditHistoryInterface,
 * newest first, and names on each divergence the last edit that touched its
 * path. A divergence no row explains keeps no actor at all: an
 * absent field, never a `null` that reads as "nobody".
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

use OCA\OpenRegister\Kernel\Contracts\SchemaEditHistoryInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Names the actor and the moment of each local change in a divergence report.
 *
 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
 */
class LocalEditAttribution {

	/**
	 * How many of a schema's most recent edits are read.
	 *
	 * @var integer
	 */
	public const MAX_EDITS = 500;

	/**
	 * Constructor.
	 *
	 * @param SchemaEditHistoryInterface $history Who edited a schema, when, and which paths.
	 * @param LoggerInterface            $logger  The logger.
	 */
	public function __construct(
		private readonly SchemaEditHistoryInterface $history,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The divergences, each with who last changed its path and when, where the trail knows.
	 *
	 * @param int                              $schemaId    The schema's id.
	 * @param array<int, array<string, mixed>> $divergences The report entries, each with a `path`.
	 *
	 * @return array<int, array<string, mixed>> The same entries, attributed where an edit touched the path.
	 *
	 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
	 */
	public function attribute(int $schemaId, array $divergences): array {
		if ($divergences === []) {
			return $divergences;
		}

		$edits = $this->edits(schemaId: $schemaId);
		foreach ($divergences as $index => $divergence) {
			$edit = self::lastEditOf(path: (string)($divergence['path'] ?? ''), edits: $edits);
			if ($edit !== null) {
				$divergences[$index] = array_merge($divergence, self::attributionOf(edit: $edit));
			}
		}

		return $divergences;
	}//end attribute()

	/**
	 * The schema's edits, newest first. An unreadable history reads as none.
	 *
	 * @param int $schemaId The schema's id.
	 *
	 * @return list<array{user: string, userName: string, at: string, cause: string, paths: list<string>}> The edits.
	 */
	private function edits(int $schemaId): array {
		try {
			return $this->history->recentEdits(schemaId: $schemaId, limit: self::MAX_EDITS);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[LocalEditAttribution] schema edits unreadable for schema ' . $schemaId . ': ' . $e->getMessage()
			);
			return [];
		}
	}//end edits()

	/**
	 * The newest edit that touched a path: the same path, a part inside it, or the part holding it.
	 *
	 * @param string                           $path  The diverged path.
	 * @param array<int, array<string, mixed>> $edits The edits, newest first.
	 *
	 * @return array<string, mixed>|null The edit, or null when none touched it.
	 */
	private static function lastEditOf(string $path, array $edits): ?array {
		if ($path === '') {
			return null;
		}

		foreach ($edits as $edit) {
			foreach (($edit['paths'] ?? []) as $edited) {
				if (self::overlaps(a: $path, b: (string)$edited) === true) {
					return $edit;
				}
			}
		}

		return null;
	}//end lastEditOf()

	/**
	 * Whether one path is the other or lies inside it.
	 *
	 * @param string $a One path.
	 * @param string $b The other.
	 *
	 * @return bool True when they name the same part or one holds the other.
	 */
	private static function overlaps(string $a, string $b): bool {
		return $a === $b || str_starts_with($a, $b . '.') === true || str_starts_with($b, $a . '.') === true;
	}//end overlaps()

	/**
	 * The fields an attributed divergence gains.
	 *
	 * @param array<string, mixed> $edit The edit.
	 *
	 * @return array<string, string> Actor, display name, moment and cause, only those the edit holds.
	 */
	private static function attributionOf(array $edit): array {
		$attribution = [
			'changedBy' => ($edit['user'] ?? ''),
			'changedByName' => ($edit['userName'] ?? ''),
			'changedAt' => ($edit['at'] ?? ''),
			'changedCause' => ($edit['cause'] ?? ''),
		];

		return array_filter($attribution, static fn (mixed $value): bool => is_string($value) === true && $value !== '');
	}//end attributionOf()
}//end class
