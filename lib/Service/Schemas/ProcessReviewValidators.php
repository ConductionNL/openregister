<?php

/**
 * ProcessReviewValidators: the reversibility and review validators the schema save checks build, behind their interfaces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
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

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Service\BulkJob\ReversibilityAnnotationValidator;
use OCA\OpenRegister\Service\BulkJob\ReversibilityAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Decision\ReviewAnnotationValidator;
use OCA\OpenRegister\Service\Decision\ReviewAnnotationValidatorInterface;

/**
 * Builds the reversibility and review validators.
 *
 * The sibling of ProcessDeclarationValidators for the two declarations that
 * the schema save checks beside the calculation ones: each builds its
 * validator with `new`, typed against the validator's interface.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class ProcessReviewValidators {

	/**
	 * A fresh reversibility annotation validator.
	 *
	 * @return ReversibilityAnnotationValidatorInterface
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function reversibility(): ReversibilityAnnotationValidatorInterface {
		return new ReversibilityAnnotationValidator();
	}//end reversibility()

	/**
	 * A fresh review annotation validator.
	 *
	 * @return ReviewAnnotationValidatorInterface
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function review(): ReviewAnnotationValidatorInterface {
		return new ReviewAnnotationValidator();
	}//end review()
}//end class
