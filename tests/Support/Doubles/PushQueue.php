<?php

/**
 * The shape of notify_push's IQueue, for test doubles.
 *
 * notify_push is not installed in the unit suite, and PHPUnit 12 removed MockBuilder::addMethods(), so a test mocks this interface instead of adding push() to stdClass.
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

interface PushQueue
{
	/**
	 * Queue one push message.
	 *
	 * @param string $message The message type, such as notify_custom.
	 * @param mixed  $body    The message body.
	 *
	 * @return void
	 */
	public function push(string $message, mixed $body): void;
}//end interface
