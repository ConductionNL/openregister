<?php

/**
 * IdentifierMatchOptions: the optional collaborators of an identifier match.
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
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\IdentifierMatch;

use OCA\OpenRegister\Kernel\Contracts\Core\DeepLinkResolverInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface;

/**
 * The collaborators an identifier match works without: a missing one means no
 * page link, or no search of a reveal-only identifier.
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */
final class IdentifierMatchOptions {

	/**
	 * Constructor.
	 *
	 * @param DeepLinkResolverInterface|null $deepLinks      The owning apps' own pages, for a match's `url`.
	 * @param ExplicitRevealInterface|null   $explicitReveal Lets the read filter on a reveal-only identifier.
	 * @param IdentifierMatchAudit|null      $audit          Logs a match on a reveal-only identifier; without it such a property is not searched.
	 */
	public function __construct(
		public readonly ?DeepLinkResolverInterface $deepLinks=null,
		public readonly ?ExplicitRevealInterface $explicitReveal=null,
		public readonly ?IdentifierMatchAudit $audit=null,
	) {
	}//end __construct()
}//end class
