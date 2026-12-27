<?php

/**
 * PhpSizeShorthand: read a PHP size shorthand such as `512M` as a byte count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\OpenRegister\Support
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Support;

/**
 * Parses the size shorthand PHP's ini directives use (`upload_max_filesize`,
 * `post_max_size`): a number with an optional K, M or G suffix.
 *
 * The capabilities document (Core) and the URL upload (Files) both read the
 * upload ceiling this way, so the parser is a Kernel value and neither names
 * the other.
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */
final class PhpSizeShorthand {

	/**
	 * Bytes per suffix letter.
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
