<?php

/**
 * The policies facets are computed under.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\FacetWeekNumberingInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;

/**
 * What decides which facets a caller gets and how their week buckets are labelled:
 * what a property declares about being searched, whether the caller may read it,
 * and which calendar's first week the week buckets follow.
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */
final class FacetPolicies {

	/**
	 * Constructor.
	 *
	 * @param PropertySearchProfileInterface    $searchProfile What a property declares about being searched.
	 * @param PropertyRbacHandlerInterface|null $propertyRbac  Withholds a facet over a property the caller may not read;
	 *                                                         absent, a governed property is withheld, which is the safe direction.
	 * @param FacetWeekNumberingInterface|null  $weekNumbering Which calendar's first week the week buckets follow; null keeps ISO weeks.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	public function __construct(
		public readonly PropertySearchProfileInterface $searchProfile,
		public readonly ?PropertyRbacHandlerInterface $propertyRbac=null,
		public readonly ?FacetWeekNumberingInterface $weekNumbering=null,
	) {
	}//end __construct()
}//end class
