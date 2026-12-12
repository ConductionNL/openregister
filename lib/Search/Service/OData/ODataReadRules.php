<?php

/**
 * ODataReadRules — the read rules every OData answer passes.
 *
 * Groups the schema-level read check, the property-level read rules, the
 * explicit-reveal mask and the doelbinding guard that ODataService applies to
 * every entity set it lists or serves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertyReadRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaPermissionCheckInterface;

/**
 * The read rules ODataService applies, as one readonly bundle.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
final class ODataReadRules {
	/**
	 * Bundle the read rules.
	 *
	 * @param SchemaPermissionCheckInterface $permissions  The schema-level read check.
	 * @param PropertyReadRulesInterface     $propertyRbac The property-level read rules.
	 * @param ExplicitRevealMaskerInterface  $masks        Masks every explicit-reveal value (no grant over OData).
	 * @param ReadPurposeCheckInterface|null $purposeGuard The doelbinding guard, null where absent.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function __construct(
		public readonly SchemaPermissionCheckInterface $permissions,
		public readonly PropertyReadRulesInterface $propertyRbac,
		public readonly ExplicitRevealMaskerInterface $masks,
		public readonly ?ReadPurposeCheckInterface $purposeGuard = null,
	) {
	}//end __construct()
}//end class
