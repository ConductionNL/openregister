<?php
/**
 * ProcessingReadsInterface: the reads of personal data a higher area registers on the processing log.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ProcessingRead;

/**
 * Registers reads of personal data on the AVG processing log.
 *
 * The processing log (Compliance) decides whether the schema opts in, which
 * activity the read is attributed to and how an entry is stored; a higher area
 * that reads objects says what it read and when the request's reads are written.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
interface ProcessingReadsInterface {

	/**
	 * Register a read of one object.
	 *
	 * @param ObjectEntity   $object The object read.
	 * @param ProcessingRead $read   The action and query of the read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
	 */
	public function recordRead(ObjectEntity $object, ProcessingRead $read): void;

	/**
	 * Register a read of a list of objects as one processing.
	 *
	 * @param array<int, ObjectEntity> $objects The objects read.
	 * @param ProcessingRead           $read    The action and query of the read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
	 */
	public function recordReadList(array $objects, ProcessingRead $read): void;

	/**
	 * Write the reads registered in this request as one batched append; a failed write stays buffered.
	 *
	 * @return integer The number of entries written, 0 on failure or an empty buffer.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function flush(): int;
}//end interface
