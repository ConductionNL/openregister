<?php

/**
 * One trusted match on a reveal-only identifier: the fact its reveal entry records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Who asked, through which app, on which property, and which rows matched.
 *
 * It holds no value: the number that was matched is never part of the entry.
 *
 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
 */
final class IdentifierMatchReveal {
	/**
	 * Name the match.
	 *
	 * @param string       $userId       Who asked ('' for a call without a user).
	 * @param string       $callingApp   The app that asked ('' when it did not say).
	 * @param string       $identifier   The identifier kind (bsn, kvk, phone).
	 * @param string       $property     The matched property.
	 * @param list<string> $matchedUuids The rows that matched; empty for no match.
	 */
	public function __construct(
		public readonly string $userId,
		public readonly string $callingApp,
		public readonly string $identifier,
		public readonly string $property,
		public readonly array $matchedUuids = [],
	) {
	}//end __construct()
}//end class
