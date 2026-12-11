<?php
/**
 * PrincipalBarReaderInterface: reads the bar in force on an account.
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
 * Answers whether an account is barred, and why.
 *
 * The request middleware (Platform) asks; instance hardening (Compliance)
 * answers and binds its bars to this contract.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
interface PrincipalBarReaderInterface {

	/**
	 * The bar on an account, or null when it is not barred.
	 *
	 * @param string $userId The account.
	 *
	 * @return array{reason: string, barredBy: string, barredAt: string}|null The bar.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function barOf(string $userId): ?array;
}//end interface
