<?php

/**
 * One migration pass over one credential's share list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The credential, its owner, the principals already granted and whether to write.
 */
final class CredentialGrantPass
{

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity        $credential The credential.
	 * @param string              $owner      The credential's owner.
	 * @param array<string, true> $present    The principals already granted, as `type:id`.
	 * @param bool                $apply      Whether to write.
	 */
	public function __construct(
		public readonly ObjectEntity $credential,
		public readonly string $owner,
		public readonly array $present,
		public readonly bool $apply,
	) {
	}//end __construct()

	/**
	 * Why an entry needs no grant, or ''.
	 *
	 * @param array{type: string, id: string, permission: string|null} $entry The share entry.
	 *
	 * @return string The reason, or ''.
	 */
	public function skipReason(array $entry): string {
		if ($entry['type'] === SharePrincipalDeriver::TYPE_USER && $entry['id'] === $this->owner) {
			return 'skipped: names the owner';
		}

		if (isset($this->present[$entry['type'].':'.$entry['id']]) === true) {
			return 'present: a grant to this principal exists';
		}

		return '';
	}//end skipReason()
}//end class
