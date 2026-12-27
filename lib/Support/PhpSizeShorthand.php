<?php
/**
 * PhpSizeShorthand: reads a PHP size shorthand such as `512M` as bytes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\OpenRegister\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Support;

/**
 * The one parser for `upload_max_filesize` and `post_max_size` style values.
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */
final class PhpSizeShorthand {

	/**
	 * Bytes per shorthand suffix.
	 *
	 * @var array<string, int>
	 */
	private const BYTE_MULTIPLIERS = [
		'k' => 1024,
		'm' => (1024 * 1024),
		'g' => (1024 * 1024 * 1024),
	];

	/**
	 * Parse a PHP size shorthand such as `512M` into bytes.
	 *
	 * @param string $value The directive value.
	 *
	 * @return int|null The byte count, or null when the value names no size.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	public static function toBytes(string $value): ?int {
		$trimmed = trim($value);
		if ($trimmed === '') {
			return null;
		}

		$matched = [];
		if (preg_match('/^(-?[0-9]+)\s*([KMGkmg]?)/', $trimmed, $matched) !== 1) {
			return null;
		}

		return ((int)$matched[1] * (self::BYTE_MULTIPLIERS[strtolower($matched[2])] ?? 1));
	}//end toBytes()
}//end class
