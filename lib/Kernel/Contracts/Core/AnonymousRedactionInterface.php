<?php

/**
 * Core port: an answer as an anonymous caller may read it.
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
 * What the anonymous envelope middleware asks of Core: redact an object answer
 * or a register/schema answer for a caller who is not signed in.
 *
 * Implemented by Service/Rbac/AnonymousEnvelope.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
interface AnonymousRedactionInterface {

	/**
	 * The output as an anonymous caller may read it, at any depth.
	 *
	 * @param mixed $data The output.
	 *
	 * @return mixed The output without the withheld `@self` fields.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function redact(mixed $data): mixed;

	/**
	 * A register or schema answer as an anonymous caller may read it.
	 *
	 * @param mixed $data The answer: one row or a `results` list of rows.
	 *
	 * @return mixed The answer without the rows' owner and authorization.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function redactConfiguration(mixed $data): mixed;
}//end interface
