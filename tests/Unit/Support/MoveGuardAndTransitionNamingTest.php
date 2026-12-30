<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: DocumentStoreMoveGuard (begin, end,
 * isMoving and assertNotMoving per register id shape: a digit string counts,
 * anything else is never moving) and LifecycleTransitionResolver (namesTransition,
 * writesDeclaredState follow the action context per object).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\DocumentStoreMoveGuard;
use OCA\OpenRegister\Service\File\DocumentStoreMoving;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\File\DocumentStoreMoveGuard::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStoreMoving::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
final class MoveGuardAndTransitionNamingTest extends TestCase {

	/**
	 * @var array<string, string>
	 */
	private array $config = [];

	private function guard(): DocumentStoreMoveGuard {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$appConfig->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->config[$key]);
			}
		);

		return new DocumentStoreMoveGuard($appConfig);
	}//end guard()

	public function testBeginAndEndPerRegister(): void {
		$guard = $this->guard();

		$guard->begin(7);
		$this->assertSame(['document_store_moving_7' => '1'], $this->config);
		$this->assertTrue($guard->isMoving(7));
		$this->assertTrue($guard->isMoving('7'));
		$this->assertFalse($guard->isMoving(8));

		$guard->end(7);
		$this->assertFalse($guard->isMoving(7));
	}//end testBeginAndEndPerRegister()

	public function testOnlyAnIntOrADigitStringNamesARegister(): void {
		$this->config['document_store_moving_7'] = '1';
		$this->config['document_store_moving_0'] = '1';
		$guard = $this->guard();

		$this->assertFalse($guard->isMoving(null));
		$this->assertFalse($guard->isMoving(''));
		$this->assertFalse($guard->isMoving('7a'));
		$this->assertFalse($guard->isMoving(' 7'));
		$this->assertFalse($guard->isMoving('-7'));
		$this->assertTrue($guard->isMoving('0'));
		$this->assertTrue($guard->isMoving(0));
	}//end testOnlyAnIntOrADigitStringNamesARegister()

	public function testOnlyTheValueOneMeansMoving(): void {
		$this->config['document_store_moving_7'] = 'yes';

		$this->assertFalse($this->guard()->isMoving(7));
	}//end testOnlyTheValueOneMeansMoving()

	public function testAssertNotMovingRefusesWithTheRegisterId(): void {
		$this->config['document_store_moving_12'] = '1';
		$guard = $this->guard();

		$guard->assertNotMoving(11);
		$guard->assertNotMoving(null);

		try {
			$guard->assertNotMoving('12');
			$this->fail('Expected the move guard to refuse.');
		} catch (DocumentStoreMoving $moving) {
			$this->assertSame(12, $moving->registerId);
		}
	}//end testAssertNotMovingRefusesWithTheRegisterId()

	public function testNamesTransitionFollowsTheDeclaredAction(): void {
		$context  = new LifecycleActionContext();
		$resolver = new LifecycleTransitionResolver(context: $context);

		$this->assertFalse($resolver->namesTransition('u-1'));
		$context->declare('u-1', 'approve');
		$this->assertTrue($resolver->namesTransition('u-1'));
		$this->assertFalse($resolver->namesTransition('u-2'));
		$context->release('u-1');
		$this->assertFalse($resolver->namesTransition('u-1'));
	}//end testNamesTransitionFollowsTheDeclaredAction()

	public function testWritesDeclaredStateFollowsTheContext(): void {
		$context  = new LifecycleActionContext();
		$resolver = new LifecycleTransitionResolver(context: $context);

		$this->assertFalse($resolver->writesDeclaredState('u-1'));
		$context->enterDeclaredState('u-1');
		$this->assertTrue($resolver->writesDeclaredState('u-1'));
		$this->assertFalse($resolver->writesDeclaredState('u-2'));
		$context->leaveDeclaredState('u-1');
		$this->assertFalse($resolver->writesDeclaredState('u-1'));
	}//end testWritesDeclaredStateFollowsTheContext()
}//end class
