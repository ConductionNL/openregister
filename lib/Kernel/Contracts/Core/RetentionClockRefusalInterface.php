<?php
/**
 * RetentionClockRefusalInterface: why an overdue record must not be destroyed yet, by its retention clocks.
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

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Core owns the retention clocks (AVG and Archiefwet) and the legal hold. The
 * AVG erasure pass (Compliance) asks through this port whether those refuse an
 * object's destruction, and reports the refusal body as it is.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
interface RetentionClockRefusalInterface {

	/**
	 * The refusal body when a legal hold or disagreeing clocks stop the object's destruction.
	 *
	 * @param ObjectEntity $object The object being swept.
	 *
	 * @return array<string, mixed>|null The refusal's response body, or null when nothing refuses.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function refusalBodyFor(ObjectEntity $object): ?array;
}//end interface
