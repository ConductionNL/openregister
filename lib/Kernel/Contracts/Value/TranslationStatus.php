<?php

/**
 * OpenRegister TranslationStatus
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Value
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The workflow status a translation row carries, as stored in `openregister_translations.status`.
 *
 * Callers outside Core name these values here instead of on the Translation entity.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
final class TranslationStatus {

	public const DRAFT = 'draft';

	public const MACHINE_TRANSLATED = 'machine_translated';

	public const HUMAN_REVIEWED = 'human_reviewed';

	public const APPROVED = 'approved';
}//end class
