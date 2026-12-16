<?php

/**
 * BulkJobServiceInterface: what callers outside the component use of BulkJobService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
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

namespace OCA\OpenRegister\Service\BulkJob;

/**
 * Create, run and steer bulk jobs over a selection of objects.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own.
 *
 * The union of four role interfaces; a caller that needs one role can depend on that role alone.
 */
interface BulkJobServiceInterface extends
	BulkJobLimitsInterface,
	BulkJobSetupInterface,
	BulkJobControlInterface,
	BulkJobProgressInterface {
}//end interface
