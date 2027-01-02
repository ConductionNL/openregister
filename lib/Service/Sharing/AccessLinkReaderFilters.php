<?php

/**
 * OpenRegister access link reader filters
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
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

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;

/**
 * The rules an access link reader applies: schema resolution, property RBAC, the public timeline and explicit-reveal masking.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkReaderFilters {
	/**
	 * Bundle the collaborators.
	 *
	 * @param SchemaMapperInterface         $schemas    Resolves the schema whose rules apply.
	 * @param PropertyAccessInterface       $properties Strips the properties the reader may not see.
	 * @param ObjectTimelineInterface       $timeline   Reads and projects the public half of the timeline.
	 * @param ExplicitRevealMaskerInterface $masks      Masks the explicit-reveal values a link never reveals.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function __construct(
		public readonly SchemaMapperInterface $schemas,
		public readonly PropertyAccessInterface $properties,
		public readonly ObjectTimelineInterface $timeline,
		public readonly ExplicitRevealMaskerInterface $masks,
	) {
	}//end __construct()
}//end class
