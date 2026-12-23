<?php

/**
 * OpenRegister Schema Import — LastCheck.
 *
 * The importSource.lastCheck block the nightly check writes: when, what upstream said, and whether an update waits.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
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

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * Builds lastCheck blocks for one run. Every block carries the run's time.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class LastCheck {

	/**
	 * Constructor.
	 *
	 * @param string $at ISO 8601 time of the run.
	 */
	public function __construct(
		public readonly string $at,
	) {
	}//end __construct()

	/**
	 * A checked schema: the upstream version read and whether its mapping changed.
	 *
	 * @param string $version       The upstream version, empty when the provider gave none.
	 * @param bool   $updateAvailable True when the fresh mapping differs from the baseline.
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the value the block carries.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function checked(string $version, bool $updateAvailable): array {
		$block = ['at' => $this->at];
		if ($version !== '') {
			$block['upstreamVersion'] = $version;
		}

		return $block + ['updateAvailable' => $updateAvailable];
	}//end checked()

	/**
	 * An unchanged upstream: the version stays and an earlier mark stays.
	 *
	 * @param array<string, mixed> $importSource The schema's importSource block.
	 * @param UpstreamVersion      $upstream     What the provider is at now.
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function unchanged(array $importSource, UpstreamVersion $upstream): array {
		$marked = (($importSource['lastCheck']['updateAvailable'] ?? false) === true);
		return $this->checked(version: $upstream->version, updateAvailable: $marked);
	}//end unchanged()

	/**
	 * A schema the run had no budget left for; the next run checks it first.
	 *
	 * @param array<string, mixed> $importSource The schema's importSource block.
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function skipped(array $importSource): array {
		$previous = (array) ($importSource['lastCheck'] ?? []);
		return ['at' => $this->at, 'skipped' => 'budget'] + array_intersect_key($previous, ['upstreamVersion' => true, 'updateAvailable' => true]);
	}//end skipped()

	/**
	 * A schema the run could not check, with the error code.
	 *
	 * @param array<string, mixed> $importSource The schema's importSource block.
	 * @param string               $error        The error code (provider_unreachable, rate_limited, reference_not_found, ...).
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function failed(array $importSource, string $error): array {
		$previous = (array) ($importSource['lastCheck'] ?? []);
		return ['at' => $this->at, 'error' => $error] + array_intersect_key($previous, ['upstreamVersion' => true, 'updateAvailable' => true]);
	}//end failed()

}//end class
