<?php

/**
 * Tests for CredentialNames: a credential reference may be its uuid or its name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/format-validators/spec.md#requirement-a-single-shared-uuid-format-validator
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Formats\UuidFormat;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CredentialNames::class)]
#[UsesClass(UuidFormat::class)]
final class CredentialNamesTest extends TestCase {

	private const UUID = '550e8400-e29b-41d4-a716-446655440000';

	/**
	 * A credential with the given name and uuid.
	 *
	 * @param string $name The name.
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private static function credential(string $name, string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['name' => $name]);

		return $object;
	}//end credential()

	/**
	 * A uuid, in either letter case, is returned as given without a lookup.
	 *
	 * @return void
	 */
	public function testAUuidIsNotLookedUpAsAName(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('searchObjectsBySlug');
		$names = new CredentialNames(objectService: $objects);

		$this->assertSame(self::UUID, $names->uuidOf(self::UUID, false, static fn (): bool => true));
		$this->assertSame(strtoupper(self::UUID), $names->uuidOf(strtoupper(self::UUID), false, static fn (): bool => true));
	}//end testAUuidIsNotLookedUpAsAName()

	/**
	 * A name resolves to the uuid of the one admitted credential carrying exactly that name.
	 *
	 * @return void
	 */
	public function testANameResolvesToTheAdmittedCredential(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn(
			[self::credential('smtp', 'uuid-a'), self::credential('smtp-old', 'uuid-b'), self::credential('smtp', 'uuid-c')]
		);
		$names = new CredentialNames(objectService: $objects);

		$this->assertSame('uuid-c', $names->uuidOf(' smtp ', true, static fn (string $uuid): bool => $uuid === 'uuid-c'));
	}//end testANameResolvesToTheAdmittedCredential()

	/**
	 * Two admitted credentials with one name are refused rather than guessed between.
	 *
	 * @return void
	 */
	public function testTwoAdmittedCredentialsWithOneNameAreRefused(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn([self::credential('smtp', 'uuid-a'), self::credential('smtp', 'uuid-c')]);
		$names = new CredentialNames(objectService: $objects);

		$this->expectException(CredentialAccessDeniedException::class);
		$names->uuidOf('smtp', false, static fn (): bool => true);
	}//end testTwoAdmittedCredentialsWithOneNameAreRefused()

	/**
	 * A name nothing carries is returned as given.
	 *
	 * @return void
	 */
	public function testAnUnknownNameIsReturnedAsGiven(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willThrowException(new \RuntimeException('no register'));
		$names = new CredentialNames(objectService: $objects);

		$this->assertSame('missing', $names->uuidOf('missing', false, static fn (): bool => true));
	}//end testAnUnknownNameIsReturnedAsGiven()
}//end class
