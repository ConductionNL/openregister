<?php
/**
 * RetentionDeclarationCheckInterface: why an `x-openregister-retention` declaration cannot be followed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Checks a retention declaration against the schema's own properties.
 *
 * Core owns the schema vocabulary and what counts as a reference property;
 * the archival declaration checks ask through this port, so they need not
 * name Core's validator.
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */
interface RetentionDeclarationCheckInterface {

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
