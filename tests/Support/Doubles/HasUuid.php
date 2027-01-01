<?php

/**
 * Something with a UUID, for test doubles.
 *
 * Stands in for an organisation entity whose getUuid() a test configures.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support\Doubles
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support\Doubles;

interface HasUuid
{
	/**
	 * The UUID.
	 *
	 * @return string|null
	 */
	public function getUuid(): ?string;
}//end interface
