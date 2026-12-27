<?php

/**
 * Core port: why a schema's inherited-appraisal declaration is refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * What Compliance asks of Core's retention annotation check when a schema is saved.
 *
 * Implemented by Service/Schemas/RetentionAnnotationValidator.
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */
interface RetentionAnnotationCheckInterface {

	/**
	 * Why a declaration is refused; none when it is sound or absent.
	 *
	 * @param mixed                $annotation The `x-openregister-retention` value.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	public function validate(mixed $annotation, array $properties): array;
}//end interface
