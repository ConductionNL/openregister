<?php

/**
 * OpenRegister RedactionProfileSourceInterface
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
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

namespace OCA\OpenRegister\Service\RedactionPolicy;

/**
 * Reads the redactionProfile objects a profile is chosen from.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
 */
interface RedactionProfileSourceInterface {

	/**
	 * Every redactionProfile object the caller may see, active or not.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	public function redactionProfileObjects(): array;
}//end interface
