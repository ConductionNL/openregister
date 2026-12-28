<?php

/**
 * One import of a mock descriptor.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * One import of a mock descriptor under its own configuration identity.
 *
 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
 */
final class MockImportRun {
	/**
	 * Hold the values.
	 *
	 * @param ShippedRegister      $register   The app and slug the mock declares.
	 * @param array<string, mixed> $descriptor The mock descriptor (file, data, registers).
	 * @param string               $configId   The configuration id the mock imports under.
	 *
	 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
	 */
	public function __construct(
		public readonly ShippedRegister $register,
		public readonly array $descriptor,
		public readonly string $configId,
	) {
	}//end __construct()

	/**
	 * Count what the mock import seeded, failing when the mock declares objects and seeded none.
	 *
	 * The old post-check asked only whether a config version existed for the
	 * slug. For a mock that is already true (the app's own descriptor stamped it
	 * at install), so `outcome: imported` was returned over an import that
	 * created nothing.
	 *
	 * @param array<string, mixed> $result What the import returned.
	 *
	 * @return array{outcome: string, reason: string|null, counts: array<string, int>}
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function seedOutcome(array $result): array {
		$declared = count(($this->descriptor['data']['components']['objects'] ?? []));
		$imported = count(($result['objects'] ?? []));
		$skipped  = (int)(($result['skipped']['objects'] ?? 0) + ($result['skipped']['seedObjects'] ?? 0));
		$counts   = ['declared' => $declared, 'imported' => $imported, 'skipped' => $skipped];

		$outcome = 'imported';
		$reason  = null;
		if ($declared > 0 && $imported === 0) {
			$outcome = 'failed';
			$reason  = sprintf(
				'%s declares %d demo object(s) but none were imported (%d skipped). The register and its schemas may have landed; the data did not.',
				$this->descriptor['file'],
				$declared,
				$skipped
			);
		}

		return ['outcome' => $outcome, 'reason' => $reason, 'counts' => $counts];
	}//end seedOutcome()
}//end class
