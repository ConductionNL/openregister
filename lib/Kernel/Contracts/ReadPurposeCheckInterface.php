<?php
/**
 * ReadPurposeCheckInterface: the doelbinding (read purpose) check, as readers outside Core need it.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Whether the caller declared a purpose that allows reading a register/schema.
 *
 * Extended by \OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface; other components
 * type against this contract (ADR-013 Rule 1).
 */
interface ReadPurposeCheckInterface {

	/**
	 * Enforce the purpose binding of a read; throws a ReadPurposeRefusal when it is refused.
	 *
	 * @param Register|null $register The register read.
	 * @param Schema|null   $schema   The schema read.
	 *
	 * @return string|null The purpose the read is bound to, null when none is required.
	 *
	 * @throws ReadPurposeRefusalReaderInterface When the read is refused.
	 */
	public function enforce(?Register $register, ?Schema $schema): ?string;

	/**
	 * Whether the read is allowed, without throwing.
	 *
	 * @param Register|null $register The register read.
	 * @param Schema|null   $schema   The schema read.
	 *
	 * @return bool True when allowed.
	 */
	public function allows(?Register $register, ?Schema $schema): bool;
}//end interface
