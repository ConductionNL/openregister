<?php

/**
 * DestructionReviewServiceInterface: what callers outside the component use of DestructionReviewService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

/**
 * The destruction review steps the archival endpoints call.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own.
 *
 * It is the union of its roles: a caller that needs one of them types against that role.
 */
interface DestructionReviewServiceInterface extends
	DestructionReviewAnswersInterface,
	DestructionReviewEntriesInterface,
	DestructionReviewRecordingInterface {
}//end interface
