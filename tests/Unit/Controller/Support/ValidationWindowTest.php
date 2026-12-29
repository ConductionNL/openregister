<?php

/**
 * Tests for ValidationWindow: the register, schema and chunk of one bulk validation request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ValidationWindow;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ValidationWindow::class)]
final class ValidationWindowTest extends TestCase {

	/**
	 * A request whose getParam answers from the given map, null for anything else.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return $request;
	}//end request()

	/**
	 * The window keeps the register and schema as sent and casts the chunk to integers.
	 *
	 * @return void
	 */
	public function testItReadsTheRegisterSchemaAndChunk(): void {
		$window = new ValidationWindow(request: $this->request(['register' => '7', 'schema' => 'person', 'limit' => '50', 'offset' => '100']));

		$this->assertSame('7', $window->register);
		$this->assertSame('person', $window->schema);
		$this->assertSame(50, $window->limit);
		$this->assertSame(100, $window->offset);
	}//end testItReadsTheRegisterSchemaAndChunk()

	/**
	 * Without a limit every object is validated, and without an offset none is skipped.
	 *
	 * @return void
	 */
	public function testNoLimitMeansAllAndNoOffsetMeansZero(): void {
		$window = new ValidationWindow(request: $this->request(['register' => 1, 'schema' => 2]));

		$this->assertNull($window->limit);
		$this->assertSame(0, $window->offset);
	}//end testNoLimitMeansAllAndNoOffsetMeansZero()

	/**
	 * A limit of zero stays zero: only a missing limit means all.
	 *
	 * @return void
	 */
	public function testAZeroLimitIsKeptAsZero(): void {
		$window = new ValidationWindow(request: $this->request(['register' => 1, 'schema' => 2, 'limit' => '0']));

		$this->assertSame(0, $window->limit);
	}//end testAZeroLimitIsKeptAsZero()

	/**
	 * The window is complete only when it names both a register and a schema.
	 *
	 * @return void
	 */
	public function testItIsCompleteOnlyWithARegisterAndASchema(): void {
		$this->assertTrue((new ValidationWindow(request: $this->request(['register' => 1, 'schema' => 2])))->isComplete());
		$this->assertFalse((new ValidationWindow(request: $this->request(['register' => 1])))->isComplete());
		$this->assertFalse((new ValidationWindow(request: $this->request(['schema' => 2])))->isComplete());
		$this->assertFalse((new ValidationWindow(request: $this->request([])))->isComplete());
	}//end testItIsCompleteOnlyWithARegisterAndASchema()
}//end class
