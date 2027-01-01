<?php

/**
 * Unit test for RunSignal.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-engine-consumer-seams/spec.md#requirement-a-server-side-signal-passes-the-same-guard-as-the-http-resume
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\RunSignal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\RunSignal::class)]
class RunSignalTest extends TestCase {

	public function testTheSignalKeepsItsPayloadActorAndNode(): void {
		$signal = new RunSignal(['approved' => true, 'note' => 'ok'], 'alice', 'node-7');

		$this->assertSame(['approved' => true, 'note' => 'ok'], $signal->payload);
		$this->assertSame('alice', $signal->actorUid);
		$this->assertSame('node-7', $signal->nodeId);
	}

	public function testTheNodeIsOptionalAndDefaultsToNull(): void {
		$signal = new RunSignal([], 'alice');

		$this->assertNull($signal->nodeId);
	}

	public function testActorReturnsTheUidOfTheActingUser(): void {
		$this->assertSame('alice', (new RunSignal([], 'alice'))->actor());
	}

	public function testActorTrimsWhitespaceAroundTheUid(): void {
		$this->assertSame('bob', (new RunSignal([], "  bob\t\n"))->actor());
	}

	public function testActorIsNullWithoutAnActingUser(): void {
		$this->assertNull((new RunSignal(['x' => 1], null))->actor());
	}

	public function testActorIsNullForAnEmptyOrBlankUid(): void {
		$this->assertNull((new RunSignal([], ''))->actor());
		$this->assertNull((new RunSignal([], "   \t"))->actor());
	}

	public function testActorLeavesTheStoredUidUntouched(): void {
		$signal = new RunSignal([], ' carol ');

		$this->assertSame('carol', $signal->actor());
		$this->assertSame(' carol ', $signal->actorUid);
	}
}//end class
