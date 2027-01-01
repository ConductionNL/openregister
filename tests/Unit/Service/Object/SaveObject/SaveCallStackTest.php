<?php

/**
 * Unit tests for SaveCallStack, the chain of saves a cascade is inside.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/reference-existence-validation/spec.md
 */
#[CoversClass(SaveCallStack::class)]
#[UsesClass(SaveCallFrame::class)]
final class SaveCallStackTest extends TestCase {

	/**
	 * A frame for an object of a schema.
	 *
	 * @param string $schema The schema slug.
	 * @param string $uuid   The object UUID.
	 *
	 * @return SaveCallFrame
	 */
	private static function frame(string $schema, string $uuid): SaveCallFrame {
		return new SaveCallFrame(schemaSlug: $schema, uuid: $uuid, register: 'reg');
	}

	public function testAPushedFrameAnswersWithItsKeyAndIsPartOfTheCycle(): void {
		$stack = new SaveCallStack();

		$this->assertSame('case:a', $stack->push(self::frame('case', 'a')));
		$this->assertSame(['case:a'], array_map(static fn (SaveCallFrame $f): string => $f->key(), (array)$stack->cycleThrough('a')));
	}

	public function testAFrameWithoutAUuidIsNotPushed(): void {
		$stack = new SaveCallStack();

		$this->assertNull($stack->push(self::frame('case', '')));
		$this->assertNull($stack->cycleThrough(''));
	}

	public function testTheSameFrameTwiceIsPushedOnce(): void {
		$stack = new SaveCallStack();
		$stack->push(self::frame('case', 'a'));

		$this->assertNull($stack->push(self::frame('case', 'a')));
		$this->assertCount(1, (array)$stack->cycleThrough('a'));
	}

	public function testTheSameUuidUnderAnotherSchemaIsItsOwnFrame(): void {
		$stack = new SaveCallStack();
		$stack->push(self::frame('case', 'a'));

		$this->assertSame('note:a', $stack->push(self::frame('note', 'a')));
		$this->assertCount(2, (array)$stack->cycleThrough('a'));
	}

	public function testACycleAnswersTheWholeChainInPushOrder(): void {
		$stack = new SaveCallStack();
		$stack->push(self::frame('case', 'a'));
		$stack->push(self::frame('task', 'b'));
		$stack->push(self::frame('note', 'c'));

		$chain = $stack->cycleThrough('b');

		$this->assertNotNull($chain);
		$this->assertSame(['case:a', 'task:b', 'note:c'], array_map(static fn (SaveCallFrame $f): string => $f->key(), $chain));
	}

	public function testAUuidNotOnTheStackIsNoCycle(): void {
		$stack = new SaveCallStack();
		$stack->push(self::frame('case', 'a'));

		$this->assertNull($stack->cycleThrough('z'));
	}

	public function testPoppingAFrameAlsoPopsEveryFrameAboveIt(): void {
		$stack = new SaveCallStack();
		$stack->push(self::frame('case', 'a'));
		$middle = $stack->push(self::frame('task', 'b'));
		$stack->push(self::frame('note', 'c'));

		$stack->pop($middle);

		$this->assertNull($stack->cycleThrough('b'));
		$this->assertNull($stack->cycleThrough('c'));
		$this->assertSame(['case:a'], array_map(static fn (SaveCallFrame $f): string => $f->key(), (array)$stack->cycleThrough('a')));
		// A popped frame may be pushed again.
		$this->assertSame('note:c', $stack->push(self::frame('note', 'c')));
	}

	public function testPoppingNullOrAnUnknownKeyChangesNothing(): void {
		$stack = new SaveCallStack();
		$stack->push(self::frame('case', 'a'));

		$stack->pop(null);
		$stack->pop('task:zz');

		$this->assertCount(1, (array)$stack->cycleThrough('a'));
	}

	public function testPoppingAnAlreadyPoppedKeyChangesNothing(): void {
		$stack = new SaveCallStack();
		$first  = $stack->push(self::frame('case', 'a'));
		$stack->pop($first);
		$stack->push(self::frame('task', 'b'));

		$stack->pop($first);

		$this->assertCount(1, (array)$stack->cycleThrough('b'));
	}
}
