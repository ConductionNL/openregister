<?php

/**
 * DeclarationDigest — the digest of one declared provider entry.
 *
 * Computed per entry over a canonical serialisation (sorted keys, no whitespace), so
 * adding an unrelated entry to a declaration file leaves every other approval standing.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-approval-is-pinned-to-a-digest-of-the-approved-declaration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * Computes the digest an approval of a declared provider is pinned to.
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-approval-is-pinned-to-a-digest-of-the-approved-declaration
 */
final class DeclarationDigest {

	/**
	 * A digest of one entry over a canonical serialisation (sorted keys, no whitespace).
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return string `sha256:` followed by the hex digest.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-approval-is-pinned-to-a-digest-of-the-approved-declaration
	 */
	public function digest(array $entry): string {
		$canonical = json_encode(
			$this->canonical(value: $entry),
			(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)
		);

		return 'sha256:' . hash('sha256', (string)$canonical);
	}//end digest()

	/**
	 * A value with every map's keys sorted, recursively; lists keep their order.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The canonical value.
	 */
	private function canonical(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		$out = [];
		foreach ($value as $key => $item) {
			$out[$key] = $this->canonical(value: $item);
		}

		if (array_is_list($out) === false) {
			ksort($out, SORT_STRING);
		}

		return $out;
	}//end canonical()
}//end class
