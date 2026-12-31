<?php

/**
 * ValidationHandler delegates validation-exception rendering and keeps the inversedBy placeholder inert.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\ValidationErrorResponseInterface;
use OCA\OpenRegister\Service\Object\ValidationHandler;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\ValidationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\CustomValidationException::class)]
class ValidationHandlerDelegationTest extends TestCase {

	/**
	 * Build a handler around the given error-response collaborator.
	 *
	 * @param ValidationErrorResponseInterface $responder The error responder.
	 *
	 * @return ValidationHandler
	 */
	private function handler(ValidationErrorResponseInterface $responder): ValidationHandler {
		return new ValidationHandler(
			validateHandler: $responder,
			catalog: $this->createMock(SchemaCatalogInterface::class),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end handler()

	/**
	 * Both exception kinds are passed through unchanged and the responder's answer is returned.
	 *
	 * @return void
	 */
	public function testHandleValidationExceptionDelegatesAndReturnsTheResponse(): void {
		$plain    = new ValidationException('bad value');
		$custom   = new CustomValidationException('custom bad', ['field' => ['nope']]);
		$first    = new JSONResponse(['a' => 1], 400);
		$second   = new JSONResponse(['b' => 2], 422);
		$responder = $this->createMock(ValidationErrorResponseInterface::class);
		$responder->expects($this->exactly(2))
			->method('handleValidationException')
			->willReturnCallback(static fn ($e) => $e === $plain ? $first : ($e === $custom ? $second : null));

		$handler = $this->handler(responder: $responder);

		$this->assertSame($first, $handler->handleValidationException($plain));
		$this->assertSame($second, $handler->handleValidationException($custom));
	}//end testHandleValidationExceptionDelegatesAndReturnsTheResponse()

	/**
	 * The inversedBy placeholder answers an empty id list and leaves the filters alone.
	 *
	 * @return void
	 */
	public function testApplyInversedByFilterIsAnInertPlaceholder(): void {
		$responder = $this->createMock(ValidationErrorResponseInterface::class);
		$responder->expects($this->never())->method('handleValidationException');
		$filters = ['owner_name' => 'x', 'status' => ['open']];

		$result = $this->handler(responder: $responder)->applyInversedByFilter($filters);

		$this->assertSame([], $result);
		$this->assertSame(['owner_name' => 'x', 'status' => ['open']], $filters);
	}//end testApplyInversedByFilterIsAnInertPlaceholder()
}//end class
