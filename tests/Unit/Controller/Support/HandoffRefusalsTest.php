<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;
use OCA\OpenRegister\Controller\Support\HandoffRefusals;
use OCA\OpenRegister\Exception\HandoffException;
use PHPUnit\Framework\TestCase;

/**
 * A missing provider is a 409, any other handoff refusal a 404, each naming its code.
 */
class HandoffRefusalsTest extends TestCase {

	/**
	 * Both refusal codes map to their status and keep the message.
	 *
	 * @return void
	 */
	public function testEachRefusalHasItsStatus(): void {
		$refusals = new HandoffRefusals();
		$missing  = $refusals->response(e: new HandoffException(errorCode: HandoffException::PROVIDER_UNAVAILABLE, message: 'none'));
		$unknown  = $refusals->response(e: new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'nope'));

		self::assertSame(expected: 409, actual: $missing->getStatus());
		self::assertSame(expected: ['error' => HandoffException::PROVIDER_UNAVAILABLE, 'message' => 'none'], actual: $missing->getData());
		self::assertSame(expected: 404, actual: $unknown->getStatus());
		self::assertSame(expected: ['error' => HandoffException::NOT_DECLARED, 'message' => 'nope'], actual: $unknown->getData());
	}//end testEachRefusalHasItsStatus()
}//end class
