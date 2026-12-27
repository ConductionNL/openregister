<?php

/**
 * FlowImportReport: the per-flow report and summary of a flow import, as pure functions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;

/**
 * Builds and reads the reports FlowPortability returns for a preview or an import.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
final class FlowImportReport {

	/**
	 * The report fields an entry starts with after its index, name, app and slug.
	 */
	public const BLANK_REPORT = [
		'uuid' => null,
		'matchedBy' => null,
		'action' => FlowPortability::ACTION_CREATE,
		'changes' => [],
		'lifecycleStatus' => null,
		'draft' => null,
		'draftVersion' => null,
		'needsPublish' => true,
		'message' => null,
	];

	/**
	 * The summary before any flow is counted.
	 */
	public const EMPTY_SUMMARY = [
		FlowPortability::ACTION_CREATE => 0,
		FlowPortability::ACTION_UPDATE => 0,
		FlowPortability::ACTION_UNCHANGED => 0,
		FlowPortability::ACTION_FAILED => 0,
		'needsPublish' => 0,
	];

	/**
	 * The report with what was stored: the uuid, slug, status and, on a draft, its version.
	 *
	 * @param array<string, mixed> $report The report.
	 * @param Flow                 $stored The stored flow.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
	 */
	public static function storedReport(array $report, Flow $stored): array {
		$report['uuid'] = (string)$stored->getUuid();
		$report['slug'] = (string)$stored->getSlug();
		$report['lifecycleStatus'] = $stored->getLifecycleStatus();
		if ($report['draft'] !== null) {
			$report['draftVersion'] = (int)$stored->getVersion();
		}

		return $report;
	}//end storedReport()

	/**
	 * Why an entry cannot be imported at all, or null.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
	 */
	public static function invalid(array $entry): ?string {
		if (trim((string)($entry['name'] ?? '')) === '') {
			return 'A flow needs a name.';
		}

		foreach (['nodes', 'edges'] as $list) {
			if (self::notAList(entry: $entry, key: $list) === true) {
				return 'A flow\'s ' . $list . ' must be a list.';
			}
		}

		return null;
	}//end invalid()

	/**
	 * Whether the entry holds the key with a value that is not a list.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 * @param string               $key   The key.
	 *
	 * @return bool
	 */
	private static function notAList(array $entry, string $key): bool {
		return array_key_exists($key, $entry) === true && is_array($entry[$key]) === false;
	}//end notAList()

	/**
	 * The report marked failed with a reason.
	 *
	 * @param array<string, mixed> $report  The report.
	 * @param string               $message Why.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
	 */
	public static function failed(array $report, string $message): array {
		$report['action'] = FlowPortability::ACTION_FAILED;
		$report['message'] = $message;
		$report['needsPublish'] = false;
		$report['draft'] = null;
		$report['draftVersion'] = null;

		return $report;
	}//end failed()

	/**
	 * The counts per action, and how many flows wait on a publish.
	 *
	 * @param list<array<string, mixed>> $report The per-flow reports.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
	 */
	public static function summary(array $report): array {
		$summary = self::EMPTY_SUMMARY;
		foreach ($report as $flow) {
			$summary[$flow['action']]++;
			if ($flow['needsPublish'] === true) {
				$summary['needsPublish']++;
			}
		}

		return $summary;
	}//end summary()
}//end class
