<?php

/**
 * OpenRegister personal token grant description
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Rbac\PersonalTokenActor;

/**
 * How a stored personal token grant is shown: its label and the answer for one record.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class PersonalTokenGrantDescription {
	/**
	 * A token label as stored and shown: trimmed, at most 200 characters, or null.
	 *
	 * @param mixed $label The submitted or stored label.
	 *
	 * @return string|null The label, or null when there is none.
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
	 * The answer for a stored record.
	 *
	 * @param string               $tokenId The token id.
	 * @param array<string, mixed> $record  The stored record.
	 *
	 * @return array<string, mixed> The answer.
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
	 * The grant of a stored record, or null when it holds none.
	 *
	 * @param array<string, mixed> $record The stored record.
	 *
	 * @return array<string, mixed>|null The grant.
	 */
	private function grantOf(array $record): ?array {
		$grant = ($record['grant'] ?? null);
		if (is_array($grant) === false) {
			return null;
		}

		return $grant;
	}//end grantOf()
}//end class
