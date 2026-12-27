<?php
/**
 * RetentionClockRefusalInterface: whether the retention clocks let an object be erased.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;

/**
 * The one question the AVG retention pass (Compliance) asks the retention clocks (Core).
 *
 * Core's RetentionClockService answers it and is bound to this contract in
 * Core's service map, so the pass no longer names the Core service.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
interface RetentionClockRefusalInterface {

	/**
	 * The refusal when the AVG and Archiefwet clocks disagree or a legal hold applies.
	 *
	 * @param ObjectEntity           $object The object being swept.
	 * @param DateTimeImmutable|null $now    Reference moment, now when omitted.
	 *
	 * @return DestructionRefusedException|null The refusal, or null when the clocks agree.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function refusalFor(ObjectEntity $object, ?DateTimeImmutable $now = null): ?DestructionRefusedException;
}//end interface
