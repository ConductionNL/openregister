<?php

/**
 * TranslationMapperInterface: what other components ask of the translations mapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\Translation\TranslationCoverageInterface;
use OCA\OpenRegister\Db\Translation\TranslationRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationRowStatusInterface;

/**
 * The translations-sidecar queries that callers outside lib/Db use.
 *
 * Bound to TranslationMapper in ConfigurationMapperRegistrar. The union of the row status port, two
 * roles under Db/Translation and the source-language backfill; a caller may depend on the thinnest
 * one that covers its use.
 */
interface TranslationMapperInterface extends
	TranslationRowStatusInterface,
	TranslationRowsInterface,
	TranslationCoverageInterface,
	TranslationSourceLanguageBackfillInterface
{
}//end interface
