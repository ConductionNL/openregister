<?php

/**
 * Where a survey invitation goes out: the object store that writes it and the link minter.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survey;

use OCA\OpenRegister\Kernel\Contracts\ObjectAccessLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * The two ports an invitation is written and linked through, bundled for SurveyInvitations.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */
final class SurveyInvitationOutlets {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface  $objects Writes the invitation.
	 * @param ObjectAccessLinksInterface $links   Mints the answering link.
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly ObjectAccessLinksInterface $links,
	) {
	}//end __construct()
}//end class
