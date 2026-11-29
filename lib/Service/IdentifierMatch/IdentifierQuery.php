<?php

/**
 * IdentifierQuery: the identifier kind, value and asking organisation of one match.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\IdentifierMatch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\IdentifierMatch;

/**
 * The inputs of one identifier match, carried together through the provider loop.
 *
 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
 */
final class IdentifierQuery {

	/**
	 * Constructor.
	 *
	 * @param string      $identifier   The identifier kind (bsn, kvk or phone).
	 * @param string      $value        The number, exactly as stored.
	 * @param string|null $organisation The asking organisation's UUID.
	 */
	public function __construct(
		public readonly string $identifier,
		public readonly string $value,
		public readonly ?string $organisation,
	) {
	}//end __construct()
}//end class
