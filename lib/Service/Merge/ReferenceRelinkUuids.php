<?php

/**
 * ReferenceRelinkUuids: the record a merge removes and the record its references move to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

/**
 * The loser and survivor uuids of one relink, and how one scalar reference moves.
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
 */
final class ReferenceRelinkUuids {

	/**
	 * Constructor.
	 *
	 * @param string $loserUuid    The record that goes away.
	 * @param string $survivorUuid The record that stays.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $loserUuid,
		public readonly string $survivorUuid,
	) {
	}//end __construct()

	/**
	 * A scalar rewritten: the survivor uuid, keeping any URI prefix of the loser's.
	 *
	 * @param string $value The scalar.
	 *
	 * @return string The survivor reference, or the value unchanged when it does not name the loser.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	public function rewriteScalar(string $value): string {
		if ($value === $this->loserUuid) {
			return $this->survivorUuid;
		}

		if (str_ends_with($value, '/' . $this->loserUuid) === true) {
			return substr($value, 0, (-strlen($this->loserUuid))) . $this->survivorUuid;
		}

		return $value;
	}//end rewriteScalar()
}//end class
