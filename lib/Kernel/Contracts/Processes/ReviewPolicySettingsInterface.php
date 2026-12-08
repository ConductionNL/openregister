<?php
/**
 * ReviewPolicySettingsInterface: checking and normalising an instance review-policy declaration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

/**
 * The instance review default, for the settings screen above Processes.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
interface ReviewPolicySettingsInterface {

	/**
	 * Check a review-policy declaration as a schema annotation is checked, and give it in its stored form.
	 *
	 * @param mixed $declaration The declaration, as a settings save carries it.
	 *
	 * @return array<string, mixed> The policy as it is stored.
	 *
	 * @throws \InvalidArgumentException When the declaration names an ownership nobody can honour.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function normalise(mixed $declaration): array;
}//end interface
