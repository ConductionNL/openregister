<?php

/**
 * Unit tests for DoriathRowDecryptor: one Doriath row into named fields, failing closed.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DoriathKeyMaterial;
use OCA\OpenRegister\Service\Credential\DoriathRowDecryptor;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeDecryptService;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeSecretRow;
use OCP\IAppConfig;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
 */
class DoriathRowDecryptorTest extends TestCase {
	private const UUID = '00000000-0000-0000-0000-000000000011';

	private FakeDecryptService $decryptService;

	protected function setUp(): void {
		$this->decryptService = new FakeDecryptService();
	}

	public function testReadsUrlColumnsAndAdditionalMembers(): void {
		$row = new FakeSecretRow(
			'row-0',
			self::UUID,
			self::cipher('the-key'),
			'https://zaken.example.nl',
			self::cipher('client-7'),
			self::cipher((string)json_encode(['mtls-key' => 'PEM']))
		);

		$fields = $this->decryptor()->rowFields($row, self::UUID);

		$this->assertSame(
			[
				'url'      => ['value' => 'https://zaken.example.nl', 'secret' => false],
				'login'    => ['value' => 'client-7', 'secret' => false],
				'key'      => ['value' => 'the-key', 'secret' => true],
				'mtls-key' => ['value' => 'PEM', 'secret' => true],
			],
			$fields
		);
		$this->assertSame(['<private-pem>', '<private-pem>', '<private-pem>'], $this->decryptService->privateKeysSeen);
	}

	public function testAdditionalMemberNeverOverwritesAColumn(): void {
		$row = new FakeSecretRow('row-0', self::UUID, self::cipher('real'), 'https://real.example', null, self::cipher((string)json_encode(['key' => 'forged', 'url' => 'https://evil.example', 'login' => 'forged-login'])));

		$fields = $this->decryptor()->rowFields($row, self::UUID);

		$this->assertSame('real', $fields['key']['value']);
		$this->assertSame('https://real.example', $fields['url']['value']);
		$this->assertSame(['value' => 'forged-login', 'secret' => true], $fields['login'], 'A member fills a column the row left empty');
	}

	public function testFailedColumnAnswersNullWithoutDecryptingTheAdditionalFields(): void {
		$row = new FakeSecretRow('row-0', self::UUID, self::cipher('k'), null, 'foreign-cipher', self::cipher('{}'));

		$this->assertNull($this->decryptor()->rowFields($row, self::UUID));
		$this->assertCount(1, $this->decryptService->privateKeysSeen, 'Only the failing login is decrypted');
	}

	public function testFailedAdditionalFieldsAnswerNull(): void {
		$row = new FakeSecretRow('row-0', self::UUID, self::cipher('k'), 'https://x.example', null, 'foreign-cipher');

		$this->assertNull($this->decryptor()->rowFields($row, self::UUID));
	}

	public function testEmptyRowAnswersNull(): void {
		$row = new FakeSecretRow('row-0', self::UUID, '');

		$this->assertNull($this->decryptor()->rowFields($row, self::UUID));
	}

	public function testMissingPrivateKeyFailsClosedWithoutCallingDoriath(): void {
		$this->assertNull($this->decryptor(privatePem: null)->decrypt(self::cipher('k'), self::UUID));
		$this->assertNull($this->decryptor(privatePem: '')->decrypt(self::cipher('k'), self::UUID));
		$this->assertSame([], $this->decryptService->privateKeysSeen);
	}

	public function testUnavailableDecryptServiceFailsClosed(): void {
		$keyMaterial = new DoriathKeyMaterial($this->credentialsManager(privatePem: '<private-pem>'), $this->createMock(IAppConfig::class));
		$logger      = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('decryption failed'));
		$decryptor = new DoriathRowDecryptor(
			keyMaterial: $keyMaterial,
			logger: $logger,
			decryptService: static function (): object {
				throw new RuntimeException('Credential store backend unavailable');
			}
		);

		$this->assertNull($decryptor->decrypt(self::cipher('k'), self::UUID));
	}

	public function testDecryptsWithThePrivateKey(): void {
		$this->assertSame('plain', $this->decryptor()->decrypt(self::cipher('plain'), self::UUID));
		$this->assertSame(['<private-pem>'], $this->decryptService->privateKeysSeen);
	}

	private static function cipher(string $plain): string {
		return 'fake-cipher:' . base64_encode($plain);
	}

	private function credentialsManager(?string $privatePem): ICredentialsManager {
		$credentialsManager = $this->createMock(ICredentialsManager::class);
		$credentialsManager->method('retrieve')->willReturn($privatePem);

		return $credentialsManager;
	}

	private function decryptor(?string $privatePem = '<private-pem>'): DoriathRowDecryptor {
		$decryptService = $this->decryptService;

		return new DoriathRowDecryptor(
			keyMaterial: new DoriathKeyMaterial($this->credentialsManager(privatePem: $privatePem), $this->createMock(IAppConfig::class)),
			logger: $this->createMock(LoggerInterface::class),
			decryptService: static fn (): object => $decryptService
		);
	}
}
