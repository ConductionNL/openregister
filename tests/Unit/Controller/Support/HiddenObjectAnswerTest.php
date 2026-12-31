<?php

/**
 * Tests for HiddenObjectAnswer: the one answer for an object that is missing or not visible to the caller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\HiddenObjectAnswer;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HiddenObjectAnswer::class)]
class HiddenObjectAnswerTest extends TestCase {

	public function testAHiddenObjectAnswersNotFoundWithTheFixedMessage(): void {
		$response = HiddenObjectAnswer::notFound();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Object not found'], $response->getData());
	}//end testAHiddenObjectAnswersNotFoundWithTheFixedMessage()

	public function testTheAnswerDoesNotDependOnWhyTheObjectIsHidden(): void {
		$this->assertEquals(HiddenObjectAnswer::notFound(), HiddenObjectAnswer::notFound());
	}//end testTheAnswerDoesNotDependOnWhyTheObjectIsHidden()
}//end class
