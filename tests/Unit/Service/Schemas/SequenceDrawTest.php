<?php

/**
 * Unit tests for SequenceDraw.
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use LogicException;
use OCA\OpenRegister\Service\Schemas\SequenceDraw;
use PHPUnit\Framework\TestCase;

/**
 * A draw keeps its number, and hands out its key only when it has one.
 */
final class SequenceDrawTest extends TestCase
{

	/**
	 * A draw keeps the number and the key it was made with.
	 *
	 * @return void
	 */
	public function testKeepsTheNumberAndTheKey(): void {
		$draw = new SequenceDraw(value: 42, randomKey: 'k1');

		$this->assertSame(expected: 42, actual: $draw->value);
		$this->assertSame(expected: 'k1', actual: $draw->requiredKey());
	}

	/**
	 * A counter draw has no key, and asking for one is refused.
	 *
	 * @return void
	 */
	public function testACounterDrawHasNoKey(): void {
		$draw = new SequenceDraw(value: 7);

		$this->assertNull(actual: $draw->randomKey);
		$this->expectException(exception: LogicException::class);
		$this->expectExceptionMessage(message: 'A random sequence is rendered with its key.');
		$draw->requiredKey();
	}

	/**
	 * An empty key counts as missing.
	 *
	 * @return void
	 */
	public function testAnEmptyKeyIsRefused(): void {
		$this->expectException(exception: LogicException::class);
		(new SequenceDraw(value: 7, randomKey: ''))->requiredKey();
	}
}
