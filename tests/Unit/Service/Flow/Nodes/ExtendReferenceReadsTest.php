<?php

/**
 * ExtendReferenceReads: the object read behind an extend-references step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceReads;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The read runs as the acting identity, is audited as a lookup, and a missing object is an error.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
#[CoversClass(ExtendReferenceReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ExtendReferenceReadsTest extends TestCase {

	/**
	 * What happened, in order: "runAs:<uid>", "lookup", "find:<id>".
	 *
	 * @var list<string>
	 */
	private array $calls = [];

	/**
	 * The reads over an object store whose find() answers with the given callable.
	 *
	 * @param callable(string): ?object $find What find() returns for an id.
	 *
	 * @return ExtendReferenceReads
	 */
	private function reads(callable $find): ExtendReferenceReads {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAs')->willReturnCallback(function (IUser $user, callable $operation) {
			$this->calls[] = 'runAs:'.$user->getUID();
			return $operation();
		});
		$objects->method('find')->willReturnCallback(function ($id) use ($find) {
			$this->calls[] = 'find:'.$id;
			return $find((string) $id);
		});

		$lookups = $this->createMock(LookupReadInterface::class);
		$lookups->method('asLookup')->willReturnCallback(function (callable $operation) {
			$this->calls[] = 'lookup';
			return $operation();
		});

		return new ExtendReferenceReads($objects, $lookups);
	}//end reads()

	private function owner(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end owner()

	public function testTheObjectIsReadAsTheOwnerInsideALookup(): void {
		$object = new ObjectEntity();
		$found  = static function (string $id) use ($object): ?object {
			if ($id === 'a-1') {
				return $object;
			}

			return null;
		};

		$read = $this->reads($found)->read($this->owner('alice'), 'a-1');

		$this->assertSame($object, $read);
		$this->assertSame(['runAs:alice', 'lookup', 'find:a-1'], $this->calls);
	}//end testTheObjectIsReadAsTheOwnerInsideALookup()

	public function testAMissingObjectIsAnError(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Object not found');

		$this->reads(static fn (string $id): ?object => null)->read($this->owner('bob'), 'gone');
	}//end testAMissingObjectIsAnError()

	public function testARefusedReadIsPassedOn(): void {
		$refusal = new RuntimeException('not allowed');

		try {
			$this->reads(static fn (string $id): ?object => throw $refusal)->read($this->owner('carol'), 'secret');
			$this->fail('A refused read returned an object.');
		} catch (RuntimeException $caught) {
			$this->assertSame($refusal, $caught);
		}

		$this->assertSame(['runAs:carol', 'lookup', 'find:secret'], $this->calls);
	}//end testARefusedReadIsPassedOn()
}//end class
