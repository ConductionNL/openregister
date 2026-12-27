<?php

/**
 * Core port: whether the retention clocks let a pass erase an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;

/**
 * What a retention pass outside Core asks of the retention clocks.
 *
 * Implemented by Service/Deletion/RetentionClockService.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
interface RetentionClockRefusalInterface {

	/**
	 * The refusal a retention pass gets for this object: a legal hold first,
	 * then a disagreement between the AVG and Archiefwet clocks.
	 *
	 * @param ObjectEntity           $object The object being swept.
	 * @param DateTimeImmutable|null $now    Reference moment, now when omitted.
	 *
	 * @return DestructionRefusedException|null The refusal, or null when the pass may erase it.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-avg-clock-and-the-archiefwet-clock-stay-apart-req-dwd-004
	 */
	public function refusalFor(ObjectEntity $object, ?DateTimeImmutable $now = null): ?DestructionRefusedException;
}//end interface
