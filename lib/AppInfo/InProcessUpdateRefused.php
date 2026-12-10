<?php

/**
 * The error RefuseInProcessUpdate throws to stop an in-process update.
 *
 * @category AppInfo
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppInfo;

use Error;

/**
 * An Error, not an Exception: Nextcloud's Repair::run() catches an Exception and runs the migrations anyway (#11363).
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-an-update-that-runs-on-the-previous-releases-registrations-stops-before-it-changes-anything
 */
final class InProcessUpdateRefused extends Error {
}//end class
