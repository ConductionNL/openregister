<?php

/**
 * OpenRegister RedactionReviewCaller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-nothing-is-written-until-a-person-has-checked-it-req-rrs-002-carried-from-filinq-req-rwb-02
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\ISession;
use OCP\IUserSession;

/**
 * Who calls the review-mark API: the signed-in person, and the session that
 * tells a person apart from an app-password login.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-nothing-is-written-until-a-person-has-checked-it-req-rrs-002-carried-from-filinq-req-rwb-02
 */
final class RedactionReviewCaller {

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession The signed-in person.
	 * @param ISession     $session     The session, to tell an app-password login apart.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-nothing-is-written-until-a-person-has-checked-it-req-rrs-002-carried-from-filinq-req-rwb-02
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly ISession $session,
	) {
	}//end __construct()
}//end class
