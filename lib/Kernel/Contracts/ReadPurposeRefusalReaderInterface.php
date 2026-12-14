<?php
/**
 * ReadPurposeRefusalReaderInterface: a refused read purpose, as callers outside Core answer it.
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

use Throwable;

/**
 * A read refused for its purpose: the HTTP status and body to answer it with.
 *
 * Extended by \OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeRefusalInterface; other components
 * catch this contract (ADR-013 Rule 1).
 */
interface ReadPurposeRefusalReaderInterface extends Throwable {

	/**
	 * The HTTP status of the refusal.
	 *
	 * @return int
	 */
	public function getStatusCode(): int;

	/**
	 * The response body of the refusal.
	 *
	 * @return array<string, mixed>
	 */
	public function toResponseBody(): array;
}//end interface
