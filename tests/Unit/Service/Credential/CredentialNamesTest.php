<?php

/**
 * Unit tests for CredentialNames: a credential reference given by name resolves to the one
 * admitted credential with exactly that name, and every failing or ambiguous lookup is handled.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialNames;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CredentialNamesTest extends TestCase {

	private const UUID_A = '11111111-1111-4111-8111-111111111111';
	private const UUID_B = '22222222-2222-4222-8222-222222222222';

	private function entity(string $uuid, string $name): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject(['name' => $name]);
		return $entity;
	}

	private function names(mixed $answer): CredentialNames {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn($answer);
		return new CredentialNames(objectService: $objects);
	}

	public function testAUuidReferenceIsReturnedWithoutASearch(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('searchObjectsBySlug');

		$uuid = (new CredentialNames(objectService: $objects))->uuidOf(ref: self::UUID_A, multitenancy: true, admits: static fn (): bool => true);

		self::assertSame(self::UUID_A, $uuid);
	}

	public function testAnUpperCaseUuidReferenceIsReturnedWithoutASearch(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('searchObjectsBySlug');

		$uuid = (new CredentialNames(objectService: $objects))->uuidOf(ref: strtoupper(self::UUID_A), multitenancy: true, admits: static fn (): bool => true);

		self::assertSame(strtoupper(self::UUID_A), $uuid);
	}

	public function testANameResolvesToTheOneAdmittedCredentialWithExactlyThatName(): void {
		$names = $this->names([
			'not an entity',
			$this->entity(uuid: self::UUID_B, name: 'github-token-old'),
			$this->entity(uuid: '', name: 'github-token'),
			$this->entity(uuid: self::UUID_A, name: 'github-token'),
			$this->entity(uuid: self::UUID_A, name: 'github-token'),
		]);

		self::assertSame(self::UUID_A, $names->uuidOf(ref: ' github-token ', multitenancy: true, admits: static fn (): bool => true));
	}

	public function testOnlyAdmittedCredentialsCount(): void {
		$names = $this->names([
			$this->entity(uuid: self::UUID_A, name: 'shared'),
			$this->entity(uuid: self::UUID_B, name: 'shared'),
		]);

		$uuid = $names->uuidOf(ref: 'shared', multitenancy: false, admits: static fn (string $uuid): bool => $uuid === self::UUID_B);

		self::assertSame(self::UUID_B, $uuid);
	}

	public function testTwoAdmittedCredentialsWithTheNameAreRefused(): void {
		$names = $this->names([
			$this->entity(uuid: self::UUID_A, name: 'shared'),
			$this->entity(uuid: self::UUID_B, name: 'shared'),
		]);

		$this->expectException(CredentialAccessDeniedException::class);
		$names->uuidOf(ref: 'shared', multitenancy: true, admits: static fn (): bool => true);
	}

	public function testAFailingSearchLeavesTheReferenceUnchanged(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willThrowException(new RuntimeException('register missing'));

		$uuid = (new CredentialNames(objectService: $objects))->uuidOf(ref: 'github-token', multitenancy: true, admits: static fn (): bool => true);

		self::assertSame('github-token', $uuid);
	}

	public function testAnUnknownNameLeavesTheReferenceUnchanged(): void {
		self::assertSame('github-token', $this->names([$this->entity(self::UUID_A, 'other-token')])->uuidOf(ref: 'github-token', multitenancy: true, admits: static fn (): bool => true));
	}

	public function testASearchThatAnswersACountLeavesTheReferenceUnchanged(): void {
		self::assertSame('github-token', $this->names(3)->uuidOf(ref: 'github-token', multitenancy: true, admits: static fn (): bool => true));
	}

	public function testTheSearchAsksTheBrokerRegisterForTheNameWithTheGivenTenancy(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('searchObjectsBySlug')->with(
			$this->callback(static fn (RegisterSchemaSlugs $target): bool => $target->register === CredentialBrokerStoreInterface::REGISTER
				&& $target->schema === CredentialBrokerStoreInterface::SCHEMA),
			['name' => 'github-token'],
			false,
			false
		)->willReturn([]);

		$uuid = (new CredentialNames(objectService: $objects))->uuidOf(ref: 'github-token', multitenancy: false, admits: static fn (): bool => true);

		self::assertSame('github-token', $uuid);
	}
}
