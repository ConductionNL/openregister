<?php

/**
 * Unit tests for CredentialNames, which turns a credential reference by name into its uuid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialNames;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A uuid or an empty reference passes unchanged; a name resolves to the one admitted credential with exactly that name.
 *
 * @covers \OCA\OpenRegister\Service\Credential\CredentialNames
 */
final class CredentialNamesTest extends TestCase {

	private const UUID_A = '11111111-2222-3333-4444-555555555555';

	private const UUID_B = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

	/**
	 * A uuid and a blank reference are returned as given, without a lookup.
	 *
	 * @return void
	 */
	public function testAUuidOrABlankReferenceIsNotLookedUp(): void {
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('searchObjectsBySlug');
		$names = new CredentialNames(objectService: $objects);

		$this->assertSame(expected: self::UUID_A, actual: $names->uuidOf(ref: self::UUID_A, multitenancy: true, admits: static fn (): bool => true));
		$this->assertSame(expected: '  ', actual: $names->uuidOf(ref: '  ', multitenancy: true, admits: static fn (): bool => true));
	}//end testAUuidOrABlankReferenceIsNotLookedUp()

	/**
	 * A name resolves to the credential with exactly that name; a near match is ignored.
	 *
	 * @return void
	 */
	public function testANameResolvesToTheCredentialWithThatExactName(): void {
		$names = $this->names(found: [$this->credential(uuid: self::UUID_A, name: 'github'), $this->credential(uuid: self::UUID_B, name: 'github-old')]);

		$this->assertSame(expected: self::UUID_A, actual: $names->uuidOf(ref: ' github ', multitenancy: false, admits: static fn (): bool => true));
	}//end testANameResolvesToTheCredentialWithThatExactName()

	/**
	 * Two admitted credentials with the same name are refused; the caller's filter can narrow them to one.
	 *
	 * @return void
	 */
	public function testAnAmbiguousNameIsRefusedUnlessTheFilterNarrowsIt(): void {
		$names = $this->names(found: [$this->credential(uuid: self::UUID_A, name: 'github'), $this->credential(uuid: self::UUID_B, name: 'github')]);

		$onlyB = static fn (string $uuid): bool => $uuid === self::UUID_B;
		$this->assertSame(expected: self::UUID_B, actual: $names->uuidOf(ref: 'github', multitenancy: true, admits: $onlyB));

		$this->expectException(exception: CredentialAccessDeniedException::class);
		$names->uuidOf(ref: 'github', multitenancy: true, admits: static fn (): bool => true);
	}//end testAnAmbiguousNameIsRefusedUnlessTheFilterNarrowsIt()

	/**
	 * An unknown name, a failed lookup or a lookup that returns no list leaves the reference as given.
	 *
	 * @return void
	 */
	public function testAnUnresolvedNameIsReturnedAsGiven(): void {
		$none = $this->names(found: []);
		$this->assertSame(expected: 'github', actual: $none->uuidOf(ref: 'github', multitenancy: true, admits: static fn (): bool => true));

		$failing = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$failing->method('searchObjectsBySlug')->willThrowException(new RuntimeException('down'));
		$broken = new CredentialNames(objectService: $failing);
		$this->assertSame(expected: 'github', actual: $broken->uuidOf(ref: 'github', multitenancy: true, admits: static fn (): bool => true));

		$counted = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$counted->method('searchObjectsBySlug')->willReturn(3);
		$count = new CredentialNames(objectService: $counted);
		$this->assertSame(expected: 'github', actual: $count->uuidOf(ref: 'github', multitenancy: true, admits: static fn (): bool => true));
	}//end testAnUnresolvedNameIsReturnedAsGiven()

	/**
	 * CredentialNames over an object service whose lookup finds the given objects.
	 *
	 * @param list<ObjectEntity> $found The objects the lookup returns.
	 *
	 * @return CredentialNames
	 */
	private function names(array $found): CredentialNames {
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn($found);

		return new CredentialNames(objectService: $objects);
	}//end names()

	/**
	 * A stored credential object.
	 *
	 * @param string $uuid The credential's uuid.
	 * @param string $name The credential's name.
	 *
	 * @return ObjectEntity
	 */
	private function credential(string $uuid, string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['name' => $name]);

		return $object;
	}//end credential()
}//end class
