<?php

/**
 * OpenRegister MagicSearchAccess
 *
 * What limits a magic table search to the rows the caller may see.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface;

/**
 * What limits a magic table search to the rows the caller may see.
 */
final readonly class MagicSearchAccess {
	/**
	 * @param MagicRbacQueryInterface             $rbacHandler         Adds the role-based access conditions
	 * @param OrganisationScopeResolverInterface $organizationHandler Adds the organisation conditions
	 * @param RelatedRowQueryApplier             $relatedRows         Applies filters on related rows
	 * @param ExplicitRevealInterface|null       $explicitReveal      The request's reveal state; a filter or sort on an
	 *                                                                explicit-reveal property is refused unless the code is trusted
	 */
	public function __construct(
		public MagicRbacQueryInterface $rbacHandler,
		public OrganisationScopeResolverInterface $organizationHandler,
		public RelatedRowQueryApplier $relatedRows,
		public ?ExplicitRevealInterface $explicitReveal = null,
	) {
	}//end __construct()
}//end class
