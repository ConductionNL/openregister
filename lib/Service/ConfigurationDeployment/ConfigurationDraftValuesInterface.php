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

use OCA\OpenRegister\Db\ConfigurationDraft;

/**
 * Drafts a configuration value or removal and lists the drafts in a set.
 *
 * One role of ConfigurationDraftsInterface: a caller that needs only this role types against it.
 */
interface ConfigurationDraftValuesInterface {
	/**
	 * Draft one pending value into a set.
	 *
	 * @param ConfigurationDraftTarget $target The set to draft into and the address of the value.
	 * @param mixed                    $value  The pending value.
	 *
	 * @return ConfigurationDraft The pending value.
	 *
	 * @throws DeploymentRefusedException When the set is closed or the address is not draftable.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function draftValue(ConfigurationDraftTarget $target, mixed $value): ConfigurationDraft;

	/**
	 * Draft the removal of one value.
	 *
	 * @param ConfigurationDraftTarget $target The set to draft into and the address of the value.
	 *
	 * @return ConfigurationDraft The pending removal.
	 *
	 * @throws DeploymentRefusedException When the set is closed or the address is not draftable.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function draftRemoval(ConfigurationDraftTarget $target): ConfigurationDraft;

	/**
	 * The pending values in a set.
	 *
	 * @param string $setUuid The set uuid.
	 *
	 * @return ConfigurationDraft[] The pending values.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function draftsIn(string $setUuid): array;
}//end interface
