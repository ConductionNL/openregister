<?php
/**
 * ProcessingReadLogInterface: registers reads of personal data on the AVG processing log.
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
 * Buffers reads of personal data for the AVG processing log and writes them.
 *
 * The processing log (Compliance) owns the schema opt-in, the attribution,
 * the fallback activity and the storage; the read registration (Processes)
 * hands it the reads through this contract. The processing log service is
 * bound to it, so the one shared instance keeps one buffer per request.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
interface ProcessingReadLogInterface {

	/**
	 * Buffer a single object read or export when its schema opts in.
	 *
	 * Fail-soft: never throws. Nothing is written until flush() runs.
	 *
	 * @param ObjectEntity   $object The object being processed.
	 * @param ProcessingRead $read   The read: action, channel and actor.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function recordRead(ObjectEntity $object, ProcessingRead $read): void;

	/**
	 * Buffer one collapsed entry for a list or search result.
	 *
	 * Fail-soft: never throws.
	 *
	 * @param array<int, ObjectEntity> $objects The list result.
	 * @param ProcessingRead           $read    The read: action, channel, actor and query.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function recordReadList(array $objects, ProcessingRead $read): void;

	/**
	 * Write the buffered entries as one batched append.
	 *
	 * Fail-soft: on a failure the buffer is kept for a retry.
	 *
	 * @return int Number of entries written (0 on failure or an empty buffer).
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function flush(): int;
}//end interface
