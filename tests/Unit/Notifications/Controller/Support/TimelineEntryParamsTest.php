<?php

/**
 * How TimelineEntryParams reads the visibility, withdrawn flag and withdrawal reason of a request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Notifications\Controller\Support\TimelineEntryParams;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(TimelineEntryParams::class)]
final class TimelineEntryParamsTest extends TestCase {

	/**
	 * Call one reader (public or private) on a TimelineEntryParams.
	 *
	 * @param string $name The method.
	 * @param mixed  $arg  Its one argument.
	 *
	 * @return mixed
	 */
	private static function read(string $name, mixed $arg): mixed {
		$params = new TimelineEntryParams(visibility: (new self('reader'))->createMock(TimelineVisibilityServiceInterface::class));

		return (new ReflectionMethod(TimelineEntryParams::class, $name))->invoke($params, $arg);
	}//end read()

	/**
	 * Only a string visibility is a requested one.
	 *
	 * @return void
	 */
	public function testRequestedVisibility(): void {
		$this->assertSame('internal', self::read('requestedVisibility', ['visibility' => 'internal']));
		$this->assertNull(self::read('requestedVisibility', []));
		$this->assertNull(self::read('requestedVisibility', ['visibility' => null]));
		$this->assertNull(self::read('requestedVisibility', ['visibility' => ['internal']]));
	}//end testRequestedVisibility()

	/**
	 * Only `true` and `'true'` ask for withdrawn entries.
	 *
	 * @return void
	 */
	public function testAsksWithdrawn(): void {
		$this->assertTrue(self::read('asksWithdrawn', ['withdrawn' => true]));
		$this->assertTrue(self::read('asksWithdrawn', ['withdrawn' => 'true']));
		$this->assertFalse(self::read('asksWithdrawn', []));
		$this->assertFalse(self::read('asksWithdrawn', ['withdrawn' => '1']));
		$this->assertFalse(self::read('asksWithdrawn', ['withdrawn' => 1]));
		$this->assertFalse(self::read('asksWithdrawn', ['withdrawn' => 'false']));
	}//end testAsksWithdrawn()

	/**
	 * The withdrawal reasons a request carries.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}>
	 */
	public static function withdrawals(): array {
		return [
			'no withdrawal'       => [['pinned' => true], null],
			'null withdrawal'     => [['withdrawn' => null], ''],
			'flag only'           => [['withdrawn' => true], ''],
			'no reason'           => [['withdrawn' => []], ''],
			'reason not a string' => [['withdrawn' => ['reason' => 5]], ''],
			'reason'              => [['withdrawn' => ['reason' => 'Duplicate']], 'Duplicate'],
			'empty reason'        => [['withdrawn' => ['reason' => '']], ''],
		];
	}//end withdrawals()

	/**
	 * A present `withdrawn` key is a withdrawal; its reason is the string it names, else empty.
	 *
	 * @param array<string, mixed> $data     The request data.
	 * @param string|null          $expected The reason.
	 *
	 * @return void
	 */
	#[DataProvider('withdrawals')]
	public function testWithdrawalReason(array $data, ?string $expected): void {
		$this->assertSame($expected, self::read('withdrawalReason', $data));
	}//end testWithdrawalReason()
}//end class
