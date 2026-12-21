<?php

/**
 * ContextDataInfo: the Opis data info of a validation context, built without Opis's static factory.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use Opis\JsonSchema\Info\DataInfo;
use Opis\JsonSchema\ValidationContext;

/**
 * Builds the DataInfo an all-errors validation error carries: the current
 * data, its type, the root, its path and the same for every parent context.
 * Gives the same result as DataInfo::fromContext().
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */
final class ContextDataInfo {

	/**
	 * The data info of a context and its parents.
	 *
	 * @param ValidationContext $context The validation context.
	 *
	 * @return DataInfo
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	public function of(ValidationContext $context): DataInfo {
		$parent     = $context->parent();
		$parentInfo = null;
		if ($parent !== null) {
			$parentInfo = $this->of(context: $parent);
		}

		return new DataInfo(
			$context->currentData(),
			$context->currentDataType(),
			$context->rootData(),
			$context->currentDataPath(),
			$parentInfo
		);
	}//end of()
}//end class
