<?php

/**
 * An erasure preview that does not exist.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewUnknownException;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An unknown preview is a 404 refusal with its own rule.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewUnknownException::class)]
final class ErasurePreviewUnknownExceptionTest extends TestCase {

	/**
	 * It is a refusal with the unknown-preview rule, a 404 and the previous exception.
	 *
	 * @return void
	 */
	public function testItIsANotFoundRefusal(): void {
		$previous  = new RuntimeException('no row');
		$exception = new ErasurePreviewUnknownException(previous: $previous);

		$this->assertInstanceOf(ErasureRefusedException::class, $exception);
		$this->assertSame('erasure-preview-unknown', $exception->getRule());
		$this->assertSame(404, $exception->getStatusCode());
		$this->assertSame($previous, $exception->getPrevious());
		$this->assertSame(
			[
				'error'   => 'ERASURE_REFUSED',
				'rule'    => 'erasure-preview-unknown',
				'message' => 'No erasure preview with that identifier exists.',
			],
			$exception->toResponseBody()
		);
	}//end testItIsANotFoundRefusal()
}//end class
