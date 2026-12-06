<?php
/**
 * ReadPurposeCheckInterface: the doelbinding (read purpose) check, for readers outside Core.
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
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Whether the caller declared a purpose that allows reading a register/schema.
 *
 * Implemented by \OCA\OpenRegister\Service\Rbac\ReadPurposeCheck (Core) over the purpose guard;
 * other components type against this contract (ADR-013 Rule 1).
 */
interface ReadPurposeCheckInterface {

	/**
	 * Enforce the purpose binding of a read.
	 *
	 * @param RegisterInterface|null $register The register read.
	 * @param SchemaInterface|null   $schema   The schema read.
	 *
	 * @return string|null The accepted purpose code, or null when none was needed.
	 *
	 * @throws ReadPurposeRefusalReaderInterface When the read is refused for its purpose.
	 */
	public function enforce(?RegisterInterface $register, ?SchemaInterface $schema): ?string;

	/**
	 * Whether the read is allowed, without throwing.
	 *
	 * @param RegisterInterface|null $register The register read.
	 * @param SchemaInterface|null   $schema   The schema read.
	 *
	 * @return bool True when no purpose is needed or the declared one is accepted.
	 */
	public function allows(?RegisterInterface $register, ?SchemaInterface $schema): bool;
}//end interface
