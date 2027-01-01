<?php

/**
 * UrlFetchRefused: a refused fetch keeps its reason next to its message.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\UrlFetchRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/specs/file-actions/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\File\UrlFetchRefused::class)]
class UrlFetchRefusedTest extends TestCase {

	public function testItCarriesTheReasonAndTheMessage(): void {
		$refused = new UrlFetchRefused(UrlFetchRefused::TOO_LARGE, 'The file is larger than the limit.');

		$this->assertInstanceOf(RuntimeException::class, $refused);
		$this->assertSame('too-large', $refused->reason);
		$this->assertSame('The file is larger than the limit.', $refused->getMessage());
	}

	public function testTheReasonCodesAreDistinct(): void {
		$codes = [
			UrlFetchRefused::REFUSED_ADDRESS,
			UrlFetchRefused::TIMEOUT,
			UrlFetchRefused::STATUS,
			UrlFetchRefused::TOO_LARGE,
			UrlFetchRefused::EMPTY,
		];

		$this->assertCount(5, array_unique($codes));
		$this->assertSame('refused-address', UrlFetchRefused::REFUSED_ADDRESS);
	}
}
