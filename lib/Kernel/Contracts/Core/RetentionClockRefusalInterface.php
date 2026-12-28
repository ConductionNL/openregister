<?php

/**
 * Core port: the refusal when an object's retention clocks disagree.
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
 * What a caller outside Core asks of the two retention clocks: whether a
 * retention pass may remove an object, or must keep it because a legal hold
 * stands or the clocks disagree.
 *
 * Implemented by Service/Deletion/RetentionClockService, which reads the AVG
 * clock and the Archiefwet clock.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface RetentionClockRefusalInterface {

	/**
	 * The refusal a retention pass gets for this object: a legal hold first, then a
	 * clock conflict, where the AVG clock has run out while the Archiefwet clock still runs.
	 *
	 * @param ObjectEntity           $object The object.
	 * @param DateTimeImmutable|null $now    The reference moment, or null for now.
	 *
	 * @return DestructionRefusedException|null The refusal, or null when the pass may proceed.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function refusalFor(ObjectEntity $object, ?DateTimeImmutable $now = null): ?DestructionRefusedException;
}//end interface
