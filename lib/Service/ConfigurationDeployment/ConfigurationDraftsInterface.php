<?php

/**
 * OpenRegister configuration drafts contract
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ConfigurationDeployment;

/**
 * The draft sets of pending configuration values: open, draft into, approve, discard.
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 *
 * It is the union of ConfigurationDraftSetsInterface (open, load, approve, discard and list draft sets, and
 * whether they need four eyes) and ConfigurationDraftValuesInterface (draft a value or a removal, list the
 * drafts in a set).
 */
interface ConfigurationDraftsInterface extends ConfigurationDraftSetsInterface, ConfigurationDraftValuesInterface {
}//end interface
