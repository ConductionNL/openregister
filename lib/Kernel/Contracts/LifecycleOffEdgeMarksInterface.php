<?php
/**
 * LifecycleOffEdgeMarksInterface: which object is being moved off its declared transitions, for which app and why.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Read side of the moves off the transitions in flight, for the audit trail.
 *
 * The lifecycle (Processes) sets the marks; the audit trail (Compliance) reads them here.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
interface LifecycleOffEdgeMarksInterface {

	/**
	 * The innermost mark on this object: the app and its reason.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return array{app: string, reason: string}|null The mark, or null for an ordinary write.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function markFor(string $uuid): ?array;
}//end interface
