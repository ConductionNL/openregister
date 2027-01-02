<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentStoreMoveGuard;
use OCA\OpenRegister\Service\File\DocumentStoreMoving;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The per-register move flag: begin sets it, end clears it, and only a
 * register whose flag is '1' holds uploads off. An id an object holds as a
 * digit string counts as that register; any other id is never moving.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveGuard::class)]
class DocumentStoreMoveGuardTest extends TestCase {

	/**
	 * The app config the flags live in.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * The guard under test.
	 *
	 * @var DocumentStoreMoveGuard
	 */
	private DocumentStoreMoveGuard $guard;

	protected function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->guard     = new DocumentStoreMoveGuard($this->appConfig);
	}

	public function testBeginSetsTheRegistersFlag(): void {
		$this->appConfig->expects($this->once())
			->method('setValueString')
			->with('openregister', 'document_store_moving_7', '1');

		$this->guard->begin(7);
	}

	public function testEndDeletesTheRegistersFlag(): void {
		$this->appConfig->expects($this->once())
			->method('deleteKey')
			->with('openregister', 'document_store_moving_7');

		$this->guard->end(7);
	}

	public function testARegisterWithItsFlagSetIsMoving(): void {
		$this->appConfig->method('getValueString')
			->with('openregister', 'document_store_moving_7', '')
			->willReturn('1');

		$this->assertTrue($this->guard->isMoving(7));
	}

	public function testADigitStringIdReadsTheSameFlag(): void {
		$this->appConfig->method('getValueString')
			->with('openregister', 'document_store_moving_42', '')
			->willReturn('1');

		$this->assertTrue($this->guard->isMoving('42'));
	}

	public function testARegisterWithoutTheFlagIsNotMoving(): void {
		$this->appConfig->method('getValueString')->willReturn('');

		$this->assertFalse($this->guard->isMoving(7));
	}

	public function testAFlagWithAnotherValueIsNotMoving(): void {
		$this->appConfig->method('getValueString')->willReturn('0');

		$this->assertFalse($this->guard->isMoving(7));
	}

	/**
	 * @return array<string, array{0: string|null}>
	 */
	public static function notAnId(): array {
		return [
			'null'          => [null],
			'empty string'  => [''],
			'uuid'          => ['5b0c1a2e-6f9d-4c3b-9a1e-2d7f8e9a0b1c'],
			'negative'      => ['-3'],
			'decimal'       => ['3.5'],
			'padded digits' => [' 3'],
		];
	}

	/**
	 * @param string|null $registerId An id that names no register.
	 *
	 * @return void
	 */
	#[DataProvider('notAnId')]
	public function testAnIdThatIsNotANumberIsNeverMovingAndReadsNoFlag(?string $registerId): void {
		$this->appConfig->expects($this->never())->method('getValueString');

		$this->assertFalse($this->guard->isMoving($registerId));
	}

	public function testAssertNotMovingLetsAWriteThroughWhenTheRegisterIsNotMoving(): void {
		$this->appConfig->method('getValueString')->willReturn('');

		$this->guard->assertNotMoving(7);
		$this->addToAssertionCount(1);
	}

	public function testAssertNotMovingRefusesAWriteNamingTheRegister(): void {
		$this->appConfig->method('getValueString')
			->with('openregister', 'document_store_moving_12', '')
			->willReturn('1');

		try {
			$this->guard->assertNotMoving('12');
			$this->fail('A write into a register being moved must be refused.');
		} catch (DocumentStoreMoving $e) {
			$this->assertSame(12, $e->registerId);
		}
	}

	public function testAssertNotMovingLetsANullRegisterThrough(): void {
		$this->appConfig->expects($this->never())->method('getValueString');

		$this->guard->assertNotMoving(null);
		$this->addToAssertionCount(1);
	}
}
