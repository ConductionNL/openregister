<?php

declare(strict_types=1);

/**
 * A uniqueness breach is worded from the write's own data and the uuid it collides with.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\UniqueConstraintRun;
use OCA\OpenRegister\Service\Schemas\UniqueConflict;
use OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UniqueConstraintRun::class)]
#[UsesClass(UniqueConflict::class)]
final class UniqueConstraintRunTest extends TestCase {

	public function testTheBreachIsWordedFromTheWritesDataAndTheCollidingUuid(): void {
		$constraint = ['name' => 'one-email', 'properties' => ['email']];
		$seen       = [];
		$evaluator  = $this->createMock(UniqueConstraintEvaluatorInterface::class);
		$evaluator->expects($this->once())->method('describeBreach')->willReturnCallback(
			static function (array $given, UniqueConflict $conflict) use (&$seen): string {
				$seen = ['constraint' => $given, 'object' => $conflict->object, 'id' => $conflict->conflictingId];
				return 'email is already used by ' . $conflict->conflictingId;
			}
		);
		$run       = new UniqueConstraintRun();
		$run->data = ['email' => 'a@example.org', 'name' => 'A'];

		$message = $run->describeBreach(evaluator: $evaluator, breach: ['constraint' => $constraint, 'conflict' => 'uuid-2']);

		$this->assertSame('email is already used by uuid-2', $message);
		$this->assertSame(
			['constraint' => $constraint, 'object' => ['email' => 'a@example.org', 'name' => 'A'], 'id' => 'uuid-2'],
			$seen
		);
	}

	public function testARunStartsEmpty(): void {
		$run = new UniqueConstraintRun();

		$this->assertSame([null, null, null, []], [$run->event, $run->object, $run->schema, $run->data]);
	}
}
