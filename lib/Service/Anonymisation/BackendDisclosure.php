<?php

/**
 * OpenRegister Anonymisation Backend Disclosure
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  ValueObject
 * @package   OCA\OpenRegister\Service\Anonymisation
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\BackendStatement;

/**
 * What a backend discloses about itself: its detector, its statement and its latest evaluation.
 *
 * Each part is optional; a backend that reports none of them has an empty disclosure.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
 */
final class BackendDisclosure {
	/**
	 * Constructor.
	 *
	 * @param DetectorVersion|null      $detector   What the backend is built from, when reported.
	 * @param BackendStatement|null     $statement  What the backend does with the text: training use and retention.
	 * @param array<string, mixed>|null $evaluation The latest measured figures against the current detector, when measured.
	 */
	public function __construct(
		public readonly ?DetectorVersion $detector=null,
		public readonly ?BackendStatement $statement=null,
		public readonly ?array $evaluation=null,
	) {
	}//end __construct()
}//end class
