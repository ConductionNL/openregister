<?php

/**
 * The Core writer port holds a property empty for one write only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\EmptyPropertyClaim;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\ObjectWrites;
use OCA\OpenRegister\Service\Object\ObjectWriteRunState;
use OCA\OpenRegister\Service\Object\ObjectWriteChecks;
use OCA\OpenRegister\Service\Object\RunLockReleaseInterface;
use OCA\OpenRegister\Service\Object\SaveObjectWriterInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The claim the mapper reads is held during the write and released after it, also on a refusal.
 *
 * @spec openspec/specs/declared-actions/spec.md
 */
class ObjectWritesFillWhileEmptyTest extends TestCase {

	protected function tearDown(): void {
		EmptyPropertyClaim::consume(uuid: 'u-1');
	}

	private function writes(): ObjectWrites {
		return new ObjectWrites(
$this->createMock(MagicObjectWriterInterface::class),
$this->createMock(SaveObjectWriterInterface::class),
new ObjectWriteChecks($this->createMock(ObjectValidatorInterface::class)),
new ObjectWriteRunState($this->createMock(RunLockReleaseInterface::class), $this->createMock(MasterRecomputeInterface::class))
);
	}

	public function testTheClaimIsHeldDuringTheWriteAndTheWritesAnswerComesBack(): void {
		$seen = null;
		$answer = $this->writes()->fillWhileEmpty(
			uuid: 'u-1',
			property: 'assignee',
			write: static function () use (&$seen): string {
				$seen = EmptyPropertyClaim::consume(uuid: 'u-1');
				EmptyPropertyClaim::hold(uuid: 'u-1', property: (string)$seen);
				return 'saved';
			}
		);

		$this->assertSame('assignee', $seen);
		$this->assertSame('saved', $answer);
		$this->assertNull(EmptyPropertyClaim::consume(uuid: 'u-1'));
	}

	public function testARefusedWriteStillReleasesTheClaim(): void {
		try {
			$this->writes()->fillWhileEmpty(uuid: 'u-1', property: 'assignee', write: static fn (): string => throw new RuntimeException('taken'));
			$this->fail('The write\'s refusal must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('taken', $e->getMessage());
		}

		$this->assertNull(EmptyPropertyClaim::consume(uuid: 'u-1'));
	}

	public function testTheMapperAnswersTheReaderPortsCount(): void {
		$this->assertTrue(is_subclass_of(MagicMapper::class, ObjectReaderInterface::class));
		$this->assertTrue(method_exists(ObjectReaderInterface::class, 'countObjectsOrFail'));
	}
}
