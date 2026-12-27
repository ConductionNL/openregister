<?php

/**
 * A node that can advise on a step config it accepts but that will cost more than needed.
 *
 * `validateConfig()` refuses a config the node cannot run. Some configs run
 * correctly and still do something the author probably did not want, such as
 * an explode step that copies its whole source record onto every item. Preflight
 * reports such advice as a warning: it never blocks a save.
 *
 * Optional, like {@see IFlowNodeConfigKeys}, so nodes in other apps keep loading.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

interface IFlowNodeConfigAdvice {

	/**
	 * Advice about a step config the node accepts, one line each; empty when there is none.
	 *
	 * @param array $config The step config.
	 *
	 * @return array<int, string> The advice lines.
	 *
	 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
	 */
	public function configAdvice(array $config): array;
}//end interface
