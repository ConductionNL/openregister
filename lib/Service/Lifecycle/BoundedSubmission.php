<?php

/**
 * OpenRegister BoundedSubmission
 *
 * A transition submission together with the declared inputs that bound it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * What a caller posted for a transition, and the transition's `inputs` list that bounds it.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
 */
final class BoundedSubmission {

	/**
	 * Pair the submission with its bound.
	 *
	 * @param array<int, mixed>    $inputs     The transition's declared `inputs` list, which bounds the payload.
	 * @param TransitionSubmission $submission The action (named in each refusal) and the caller-supplied payload.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public readonly array $inputs,
		public readonly TransitionSubmission $submission,
	) {
	}//end __construct()
}//end class
