<?php

/**
 * CredentialNamesTest — a credential name resolves to the one admitted credential with exactly that name.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/credential-broker-ref-by-name/specs/credential-broker/spec.md#requirement-a-credential-reference-may-be-the-credentials-name
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(CredentialNames::class)]
final class CredentialNamesTest extends TestCase {

	private const UUID_A = '11111111-1111-4111-8111-111111111111';
	private const UUID_B = '22222222-2222-4222-8222-222222222222';

	private static function credential(string $uuid, string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['name' => $name]);
		return $object;
	}

	private function names(array|int $found): CredentialNames {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn($found);
		return new CredentialNames($objects);
	}

	public function testAUuidIsNeverLookedUpAsAName(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('searchObjectsBySlug');

		$this->assertSame(self::UUID_A, (new CredentialNames($objects))->uuidOf(self::UUID_A, true, static fn (): bool => true));
	}

	public function testANameResolvesToTheOneCredentialWithExactlyThatName(): void {
		$names = $this->names([
			'not an object',
			self::credential(self::UUID_B, 'Mailer (old)'),
			self::credential('', 'Mailer'),
			self::credential(self::UUID_A, 'Mailer'),
			self::credential(self::UUID_A, 'Mailer'),
		]);

		$this->assertSame(self::UUID_A, $names->uuidOf('Mailer', true, static fn (): bool => true));
	}

	public function testOnlyAdmittedCredentialsCount(): void {
		$names = $this->names([self::credential(self::UUID_A, 'Mailer'), self::credential(self::UUID_B, 'Mailer')]);

		$this->assertSame(self::UUID_B, $names->uuidOf('Mailer', false, static fn (string $uuid): bool => $uuid === self::UUID_B));
	}

	public function testTwoAdmittedCredentialsWithTheNameAreRefused(): void {
		$names = $this->names([self::credential(self::UUID_A, 'Mailer'), self::credential(self::UUID_B, 'Mailer')]);

		$this->expectException(CredentialAccessDeniedException::class);
		$names->uuidOf('Mailer', true, static fn (): bool => true);
	}

	public function testAnUnknownNameOrAFailingSearchLeavesTheReferenceUnchanged(): void {
		$this->assertSame('Mailer', $this->names([self::credential(self::UUID_A, 'Other')])->uuidOf('Mailer', true, static fn (): bool => true));
		$this->assertSame('Mailer', $this->names(0)->uuidOf('Mailer', true, static fn (): bool => true));

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsBySlug')->willThrowException(new RuntimeException('down'));
		$this->assertSame('Mailer', (new CredentialNames($objects))->uuidOf('Mailer', true, static fn (): bool => true));
	}
}
