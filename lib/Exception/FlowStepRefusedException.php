<?php

/**
 * A flow step that refuses, with details a caller can list.
 *
 * A node throws this instead of a plain exception when its refusal has parts
 * the caller shows one by one (for example the items that block a share). The
 * failed step's run-log entry keeps the details, and a synchronous action run
 * that ends on that step answers 422 with them.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/action-refusal-carries-details/specs/object-actions/spec.md#requirement-a-steps-refusal-can-carry-details-to-the-actions-answer
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use RuntimeException;
use Throwable;

/**
 * Raised by a flow node that refuses with details.
 *
 * @spec openspec/changes/action-refusal-carries-details/specs/object-actions/spec.md#requirement-a-steps-refusal-can-carry-details-to-the-actions-answer
 */
class FlowStepRefusedException extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string               $message  The sentence the caller reads.
	 * @param array<string, mixed> $details  JSON-safe details of the refusal.
	 * @param Throwable|null       $previous Previous exception.
	 *
	 * @spec openspec/changes/action-refusal-carries-details/specs/object-actions/spec.md#requirement-a-steps-refusal-can-carry-details-to-the-actions-answer
	 */
	public function __construct(
		string $message,
		private readonly array $details=[],
		?Throwable $previous=null,
	) {
		parent::__construct(message: $message, code: 422, previous: $previous);
	}//end __construct()

	/**
	 * The refusal's details.
	 *
	 * @return array<string, mixed> The details.
	 *
	 * @spec openspec/changes/action-refusal-carries-details/specs/object-actions/spec.md#requirement-a-steps-refusal-can-carry-details-to-the-actions-answer
	 */
	public function getDetails(): array {
		return $this->details;
	}//end getDetails()

	/**
	 * The details of the first refusal on an error's chain, or none.
	 *
	 * @param Throwable $error The failure, possibly wrapping a refusal.
	 *
	 * @return array<string, mixed> The details; empty when no refusal carries any.
	 *
	 * @spec openspec/changes/action-refusal-carries-details/specs/object-actions/spec.md#requirement-a-steps-refusal-can-carry-details-to-the-actions-answer
	 */
	public static function detailsOf(Throwable $error): array {
		$current = $error;
		while ($current !== null) {
			if (($current instanceof self) === true && $current->getDetails() !== []) {
				return $current->getDetails();
			}

			$current = $current->getPrevious();
		}

		return [];
	}//end detailsOf()
}//end class
