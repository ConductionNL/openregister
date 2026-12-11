<?php

/**
 * Core port: build an RFC 9457 problem document.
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

use OCA\OpenRegister\Service\Oas\ProblemDescription;
use OCA\OpenRegister\Service\Oas\ProblemStatement;

/**
 * What a caller outside Core asks of problem details (core.md section 3.2).
 *
 * Implemented by Service/Oas/ProblemDetailsBuilder. Service/Oas/ProblemDetailsBuilderInterface
 * extends this port, so its existing readers, and CONTENT_TYPE read through it, resolve unchanged.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ProblemDetailsInterface {

	/**
	 * The media type of a problem document.
	 *
	 * @var string
	 */
	public const CONTENT_TYPE = 'application/problem+json';

	/**
	 * Build a problem document from a stated problem.
	 *
	 * @param ProblemStatement $statement Status, title, description and extension fields.
	 *
	 * @return array<string, mixed> The problem-json payload.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function build(ProblemStatement $statement): array;

	/**
	 * Wrap a list of validation errors as a 422 problem document.
	 *
	 * @param array              $errors      List of validation errors (each free-form, typically `{path, message}`).
	 * @param ProblemDescription $description The optional explanation and instance URI ('' = omit); its type is ignored.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function validationFailed(array $errors, ProblemDescription $description=new ProblemDescription()): array;
}//end interface
