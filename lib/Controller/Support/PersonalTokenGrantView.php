<?php

/**
 * OpenRegister PersonalTokenGrantView
 *
 * How a stored token grant is described to its owner.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Rbac\PersonalTokenActor;

/**
 * The described form of a stored token grant record, and the label rule.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class PersonalTokenGrantView {

	/**
	 * A token's label: trimmed, at most 200 characters, or null when empty or not a string.
	 *
	 * @param mixed $label The label as sent or stored.
	 *
	 * @return string|null The label, or null.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function labelOf(mixed $label): ?string {
		if (is_string($label) === false || trim($label) === '') {
			return null;
		}

		return mb_substr(trim($label), 0, 200);
	}//end labelOf()

	/**
	 * The record as the account page shows it.
	 *
	 * @param string               $tokenId The token id.
	 * @param array<string, mixed> $record  The stored record.
	 *
	 * @return array<string, mixed> `{tokenId, label, actorVia, grant, readable, issuedBy, issuedAt, renewals}`.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function describe(string $tokenId, array $record): array {
		$grant = $this->grantOf(record: $record);

		return [
			'tokenId'  => $tokenId,
			'label'    => $this->labelOf(label: ($record['label'] ?? null)),
			'actorVia' => PersonalTokenActor::idOf(tokenId: $tokenId),
			'grant'    => $grant,
			'readable' => ($grant !== null),
			'issuedBy' => ($record['issuedBy'] ?? null),
			'issuedAt' => ($record['issuedAt'] ?? null),
			'renewals' => ($record['renewals'] ?? []),
		];
	}//end describe()

	/**
	 * The stored grant, or null when the record carries none readable.
	 *
	 * @param array<string, mixed> $record The stored record.
	 *
	 * @return array<string, mixed>|null
	 */
	private function grantOf(array $record): ?array {
		$grant = ($record['grant'] ?? null);
		if (is_array($grant) === false) {
			return null;
		}

		return $grant;
	}//end grantOf()
}//end class
