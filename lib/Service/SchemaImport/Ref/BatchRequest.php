<?php

/**
 * OpenRegister Schema Import — what a reference batch is asked to do.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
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

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

/**
 * The context of the root document and the user's reference plan.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class BatchRequest {

	/**
	 * Constructor.
	 *
	 * @param RefContext    $context Provider and bound-schema lookup.
	 * @param ReferencePlan $plan    The user's decisions for the root's references.
	 */
	public function __construct(
		public readonly RefContext $context,
		public readonly ReferencePlan $plan
	) {
	}//end __construct()

}//end class
