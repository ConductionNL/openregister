<?php
/**
 * AudienceGroupCheckInterface: whether the current reader is in a timeline entry's audience groups.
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
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Answers whether the current reader may read something restricted to a list of groups.
 *
 * Implemented by \OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience (Notifications);
 * Files reaches it only through this contract (ADR-013 Rule 1).
 */
interface AudienceGroupCheckInterface {

	/**
	 * Whether the current reader may read something restricted to these groups.
	 *
	 * @param array<int, string> $audience The groups named, empty for none.
	 *
	 * @return boolean True for no groups, or a reader in one of them.
	 */
	public function mayReadGroups(array $audience): bool;
}//end interface
