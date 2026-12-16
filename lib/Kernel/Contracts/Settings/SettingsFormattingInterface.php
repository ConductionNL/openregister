<?php

/**
 * SettingsFormattingInterface: one role of AppSettingsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Settings;

/**
 * Format values for the settings page: memory limits to bytes, bytes to text, and a masked token.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface}, which extends it.
 */
interface SettingsFormattingInterface {

	/**
	 * Convert memory limit string to bytes.
	 *
	 * @param string $memoryLimit Memory limit string (e.g., '128M', '1G').
	 *
	 * @return int Memory limit in bytes.
	 *
	 * @spec exclude Pure memory-limit-string-to-bytes parsing helper; no orchestration or persisted state.
	 */
	public function convertToBytes(string $memoryLimit): int;

	/**
	 * Format bytes into human readable format
	 *
	 * @param int $bytes Number of bytes.
	 * @param int $precision Decimal precision.
	 *
	 * @return string Formatted string.
	 *
	 * @spec exclude Pure byte-to-human-readable formatting helper; no orchestration or persisted state.
	 */
	public function formatBytes(int $bytes, int $precision = 2): string;

	/**
	 * Mask sensitive token for display.
	 *
	 * Shows first 4 and last 4 characters, masks the middle.
	 *
	 * @param string $token The token to mask.
	 *
	 * @return string The masked token.
	 *
	 * @spec exclude Pure display helper masking the middle of a token; no orchestration or persisted state.
	 */
	public function maskToken(string $token): string;
}//end interface
