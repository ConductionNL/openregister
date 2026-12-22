<?php

/**
 * OpenRegister PartyMergeMemos
 *
 * The merge memo a party merge writes into a contact link's metadata.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Support;

use JsonException;

/**
 * Reads and writes the merge memo in a link's JSON metadata.
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */
class PartyMergeMemos
{
	/**
	 * The metadata key recording which merge moved a link.
	 */
	public const KEY = 'partyMerge';

	/**
	 * The merge memo on a link's metadata, [] when there is none.
	 *
	 * @param string|null $metadata The JSON-encoded metadata.
	 *
	 * @return array<string, mixed> The memo.
	 */
	public function memoOf(?string $metadata): array {
		$decoded = $this->decode(metadata: $metadata);
		$memo = ($decoded[self::KEY] ?? null);
		if (is_array($memo) === false) {
			return [];
		}

		return $memo;
	}//end memoOf()

	/**
	 * The metadata with the merge memo written into it.
	 *
	 * @param string|null $metadata The JSON-encoded metadata.
	 * @param array<string, mixed> $memo The memo.
	 *
	 * @return string The JSON-encoded metadata.
	 */
	public function withMemo(?string $metadata, array $memo): string {
		$decoded = $this->decode(metadata: $metadata);
		$decoded[self::KEY] = $memo;

		return (string)json_encode($decoded);
	}//end withMemo()

	/**
	 * The metadata with the merge memo taken out again.
	 *
	 * @param string|null $metadata The JSON-encoded metadata.
	 *
	 * @return string|null The JSON-encoded metadata, null when nothing is left.
	 */
	public function withoutMemo(?string $metadata): ?string {
		$decoded = $this->decode(metadata: $metadata);
		unset($decoded[self::KEY]);
		if ($decoded === []) {
			return null;
		}

		return (string)json_encode($decoded);
	}//end withoutMemo()

	/**
	 * A link's metadata as an array; absent, empty or malformed metadata is [].
	 *
	 * @param string|null $metadata The JSON-encoded metadata.
	 *
	 * @return array<string, mixed> The metadata.
	 */
	private function decode(?string $metadata): array {
		try {
			$decoded = json_decode((string)$metadata, true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			$decoded = null;
		}

		if (is_array($decoded) === true) {
			return $decoded;
		}

		return [];
	}//end decode()
}//end class
