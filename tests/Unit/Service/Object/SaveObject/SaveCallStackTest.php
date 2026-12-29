<?php

/**
 * Unit tests for the save call stack.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack;
use PHPUnit\Framework\TestCase;

/**
 * SaveCallStackTest.
 */
class SaveCallStackTest extends TestCase {


	/**
	 * Build a frame.
	 *
	 * @param string $slug The schema slug.
	 * @param string $uuid The object uuid.
	 *
	 * @return SaveCallFrame The frame.
	 */
	private function frame(string $slug, string $uuid): SaveCallFrame {
		return new SaveCallFrame(schemaSlug: $slug, uuid: $uuid, register: 'reg');
	}//end frame()


	/**
	 * A pushed frame returns its key, which is the schema slug and uuid.
	 *
	 * @return void
	 */
	public function testPushReturnsTheFrameKey(): void {
		self::assertSame('case:u-1', (new SaveCallStack())->push($this->frame('case', 'u-1')));
	}//end testPushReturnsTheFrameKey()


	/**
	 * A frame without a uuid, or one already on the stack, is not pushed.
	 *
	 * @return void
	 */
	public function testEmptyUuidAndRepeatedFramesAreNotPushed(): void {
		$stack = new SaveCallStack();

		self::assertNull($stack->push($this->frame('case', '')));
		self::assertSame('case:u-1', $stack->push($this->frame('case', 'u-1')));
		self::assertNull($stack->push($this->frame('case', 'u-1')));
	}//end testEmptyUuidAndRepeatedFramesAreNotPushed()


	/**
	 * The same uuid under another schema is another frame.
	 *
	 * @return void
	 */
	public function testSameUuidUnderAnotherSchemaIsAnotherFrame(): void {
		$stack = new SaveCallStack();
		$stack->push($this->frame('case', 'u-1'));

		self::assertSame('task:u-1', $stack->push($this->frame('task', 'u-1')));
	}//end testSameUuidUnderAnotherSchemaIsAnotherFrame()


	/**
	 * A uuid already on the stack is a cycle and the whole stack is returned; others are not.
	 *
	 * @return void
	 */
	public function testCycleThroughReturnsTheStackWhenTheUuidIsOnIt(): void {
		$stack = new SaveCallStack();
		$first = $this->frame('case', 'u-1');
		$next  = $this->frame('task', 'u-2');
		$stack->push($first);
		$stack->push($next);

		self::assertSame([$first, $next], $stack->cycleThrough('u-1'));
		self::assertNull($stack->cycleThrough('u-3'));
		self::assertNull($stack->cycleThrough(''));
	}//end testCycleThroughReturnsTheStackWhenTheUuidIsOnIt()


	/**
	 * Popping a frame removes it and every frame pushed after it.
	 *
	 * @return void
	 */
	public function testPopRemovesTheFrameAndThoseAboveIt(): void {
		$stack = new SaveCallStack();
		$first = $this->frame('case', 'u-1');
		$stack->push($first);
		$key = $stack->push($this->frame('task', 'u-2'));
		$stack->push($this->frame('note', 'u-3'));

		$stack->pop($key);

		self::assertSame([$first], $stack->cycleThrough('u-1'));
		self::assertNull($stack->cycleThrough('u-2'));
		self::assertNull($stack->cycleThrough('u-3'));
		self::assertSame('task:u-2', $stack->push($this->frame('task', 'u-2')));
	}//end testPopRemovesTheFrameAndThoseAboveIt()


	/**
	 * Popping a null or unknown key changes nothing.
	 *
	 * @return void
	 */
	public function testPopOfNullOrUnknownKeyIsANoOp(): void {
		$stack = new SaveCallStack();
		$first = $this->frame('case', 'u-1');
		$stack->push($first);

		$stack->pop(null);
		$stack->pop('task:nope');

		self::assertSame([$first], $stack->cycleThrough('u-1'));
	}//end testPopOfNullOrUnknownKeyIsANoOp()
}//end class
