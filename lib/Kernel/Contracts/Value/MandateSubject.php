<?php

/**
 * MandateSubject: what a mandate question is asked about.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The subject object, the register it lives in and the schema to check against when there is no subject.
 *
 * Every part is optional: a question names a subject object, a schema, or both.
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
 */
final readonly class MandateSubject {

	/**
	 * Constructor.
	 *
	 * @param string|null $objectUuid The subject object, if any.
	 * @param int|null    $registerId The register the subject lives in, if known.
	 * @param int|null    $schemaId   The schema to check against when there is no subject.
	 */
	public function __construct(
		public ?string $objectUuid = null,
		public ?int $registerId = null,
		public ?int $schemaId = null,
	) {
	}//end __construct()
}//end class
