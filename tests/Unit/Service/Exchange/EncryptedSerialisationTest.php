<?php

/**
 * Encrypted instance sets: the serialisation, the job wiring and the load.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Exchange
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\Configuration\ExportHandler;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use OCA\OpenRegister\Service\Exchange\ExportKeyService;
use OCA\OpenRegister\Service\Exchange\InstanceSetEncryption;
use OCA\OpenRegister\Service\Exchange\JobKeyRequest;
use OCA\OpenRegister\Service\Exchange\OneUseJobKey;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCA\OpenRegister\Service\Import\InstanceAppConfigReader;
use OCA\OpenRegister\Service\Import\InstanceSecretFilter;
use OCA\OpenRegister\Service\Import\InstanceSetJobs;
use OCA\OpenRegister\Service\Import\InstanceSetJobsServices;
use OCA\OpenRegister\Service\Import\InstanceSetLoader;
use OCA\OpenRegister\Service\Import\InstanceSetObjectReaders;
use OCA\OpenRegister\Service\Import\InstanceSetSerialiser;
use OCA\OpenRegister\Tests\Unit\Service\Import\InMemoryRunRecords;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__).'/Import/InMemoryRunRecords.php';

/**
 * Field values travel only inside encryption, the job never holds a passphrase,
 * and a load verifies to the final chunk before anything is written (D-3, D-4, D-5).
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
 */
class EncryptedSerialisationTest extends TestCase {

	private const PASSPHRASE = 'correct horse battery staple';

	private const TITLE = 'Vertrouwelijk dossier Jansen';

	/** @var array<string, string> One-use job keys by credential id. */
	private array $jobKeys = [];

	/** @var list<string> */
	private array $cleanup = [];

	protected function tearDown(): void {
		foreach ($this->cleanup as $path) {
			@unlink($path);
		}
	}

	public function testAPlainSetLeavesFieldEncryptedValuesOutAndListsThem(): void {
		$set = $this->serialiser()->serialise();

		$object = $set['registers']['dossiers']['components']['objects'][0];
		$this->assertArrayNotHasKey('bsn', $object);
		$this->assertSame(self::TITLE, $object['title']);
		$this->assertSame([['register' => 'dossiers', 'schema' => 'dossier', 'property' => 'bsn']], $set['omittedFields']);
	}

	public function testAnEncryptedSetCarriesTheOpenedValue(): void {
		$set = $this->serialiser()->serialiseEncrypted();

		$this->assertSame('123456782', $set['registers']['dossiers']['components']['objects'][0]['bsn']);
		$this->assertSame([], $set['omittedFields']);
	}

	public function testAnEncryptedExportHoldsNoPassphraseAndNoReadableContent(): void {
		$jobs = $this->jobs(loader: $this->createMock(InstanceSetLoader::class));
		$job  = $jobs->queueSerialise('admin', ['mode' => 'passphrase', 'passphrase' => self::PASSPHRASE]);

		$this->assertStringNotContainsString(self::PASSPHRASE, (string)json_encode($job));
		$this->assertSame('passphrase', $job['selection']['encryption']['mode']);
		$this->assertArrayHasKey($job['selection']['encryption']['credential'], $this->jobKeys);

		$done = $jobs->run($job);
		$path = $jobs->setFileOf($done['id']);
		$this->cleanup[] = $path;

		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state']);
		$this->assertStringEndsWith('.orsetenc', $path);
		$bytes = (string)file_get_contents($path);
		$this->assertStringStartsWith(EncryptedSetHeader::MAGIC, $bytes);
		$this->assertStringNotContainsString(self::TITLE, $bytes);
		$this->assertStringNotContainsString('123456782', $bytes);
		$this->assertSame([], $this->jobKeys, 'the one-use key is gone after the job');
	}

	public function testTheRightPassphraseLoadsTheSetWithTheOpenedValue(): void {
		$path   = $this->encryptedExport();
		$loaded = null;
		$loader = $this->createMock(InstanceSetLoader::class);
		$loader->expects($this->once())->method('load')->willReturnCallback(
			static function (array $set) use (&$loaded): array {
				$loaded = $set;
				return [['kind' => 'register', 'item' => 'dossiers', 'status' => 'loaded']];
			}
		);
		$jobs = $this->jobs(loader: $loader);

		$job  = $jobs->queueLoad('admin', $path, ['mode' => 'passphrase', 'passphrase' => self::PASSPHRASE]);
		$this->assertStringNotContainsString(self::PASSPHRASE, (string)json_encode($job));
		$done = $jobs->run($job);

		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state']);
		$this->assertSame('123456782', $loaded['registers']['dossiers']['components']['objects'][0]['bsn']);
		$this->assertSame([], $this->jobKeys);
	}

	public function testAWrongPassphraseOrAChangedByteWritesNothing(): void {
		$loader = $this->createMock(InstanceSetLoader::class);
		$loader->expects($this->never())->method('load');
		$jobs = $this->jobs(loader: $loader);

		$wrong = $jobs->run($jobs->queueLoad('admin', $this->encryptedExport(), ['mode' => 'passphrase', 'passphrase' => 'not the passphrase at all']));
		$this->assertSame(RunRecordsInterface::STATE_FAILED, $wrong['state']);
		$this->assertSame('This file was changed or the key is wrong.', $wrong['report']['error']);

		$path  = $this->encryptedExport();
		$bytes = (string)file_get_contents($path);
		$bytes[strlen($bytes) - 20] = chr(ord($bytes[strlen($bytes) - 20]) ^ 1);
		file_put_contents($path, $bytes);
		$changed = $jobs->run($jobs->queueLoad('admin', $path, ['mode' => 'passphrase', 'passphrase' => self::PASSPHRASE]));
		$this->assertSame(RunRecordsInterface::STATE_FAILED, $changed['state']);
		$this->assertSame($wrong['report']['error'], $changed['report']['error'], 'a changed file and a wrong key give the same answer');
		$this->assertSame([], $this->jobKeys);
	}

	public function testAnEncryptedSetWithoutAKeyIsRefusedBeforeQueueing(): void {
		$jobs = $this->jobs(loader: $this->createMock(InstanceSetLoader::class));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('This instance set is encrypted');
		$jobs->queueLoad('admin', $this->encryptedExport());
	}

	public function testAMalformedBlockOrNoOrganisationIsRefused(): void {
		$encryption = $this->encryption(organisation: null);
		try {
			$encryption->forJob(['mode' => 'rot13'], 'job', 'admin');
			$this->fail('a mode other than passphrase or key is refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('passphrase or key', $e->getMessage());
		}

		$this->expectExceptionMessage(InstanceSetEncryption::NO_ORGANISATION);
		$encryption->forJob(['mode' => 'passphrase', 'passphrase' => self::PASSPHRASE], 'job', 'admin');
	}

	public function testAnExportKeyEntryNamesOnlyTheKeyId(): void {
		$entry = $this->encryption(organisation: 'org-1')->forJob(['mode' => 'key', 'keyId' => 'cred-9'], 'job', 'admin');

		$this->assertSame(['mode' => 'key', 'keyId' => 'cred-9', 'organisation' => 'org-1'], $entry);
	}

	/**
	 * An encrypted export of the fixture register, as a file outside the job store.
	 */
	private function encryptedExport(): string {
		$jobs = $this->jobs(loader: $this->createMock(InstanceSetLoader::class));
		$done = $jobs->run($jobs->queueSerialise('admin', ['mode' => 'passphrase', 'passphrase' => self::PASSPHRASE]));
		$copy = tempnam(sys_get_temp_dir(), 'orsetenc');
		copy($jobs->setFileOf($done['id']), $copy);
		$this->cleanup[] = $copy;
		$this->cleanup[] = $jobs->setFileOf($done['id']);

		return $copy;
	}

	private function jobs(InstanceSetLoader $loader): InstanceSetJobs {
		return new InstanceSetJobs(
			new InMemoryRunRecords(),
			new InstanceSetJobsServices(
				$this->createMock(IJobList::class),
				$this->serialiser(),
				$loader,
				$this->encryption(organisation: 'org-1')
			)
		);
	}

	/**
	 * The encryption service with fast KDF limits and an in-memory one-use key store.
	 */
	private function encryption(?string $organisation): InstanceSetEncryption {
		$keys = $this->createMock(ExportKeyService::class);
		$keys->method('passphraseHeader')->willReturnCallback(
			static fn (): EncryptedSetHeader => EncryptedSetHeader::forPassphrase(
				random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES),
				1,
				8192
			)
		);
		$keys->method('passphraseKey')->willReturnCallback(
			static function (string $passphrase, EncryptedSetHeader $header): string {
				if (mb_strlen($passphrase) < 12) {
					throw new InvalidArgumentException('A passphrase has at least 12 characters.');
				}

				return sodium_crypto_pwhash(
					SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES,
					$passphrase,
					sodium_base642bin($header->fields['salt'], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
					$header->fields['opslimit'],
					$header->fields['memlimit'],
					SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13
				);
			}
		);

		$jobKeys = $this->createMock(OneUseJobKey::class);
		$jobKeys->method('store')->willReturnCallback(
			function (JobKeyRequest $job, string $key): string {
				$id = 'cred-'.count($this->jobKeys).'-'.bin2hex(random_bytes(2));
				$this->jobKeys[$id] = $key;
				return $id;
			}
		);
		$jobKeys->method('withKey')->willReturnCallback(
			function (array $entry, callable $work): mixed {
				$key = $this->jobKeys[$entry['credential']];
				try {
					return $work($key);
				} finally {
					unset($this->jobKeys[$entry['credential']]);
				}
			}
		);

		$active = $this->createMock(ActiveOrganisationReaderInterface::class);
		$active->method('activeOrganisationUuid')->willReturn($organisation);

		return new InstanceSetEncryption($keys, $jobKeys, $active);
	}

	/**
	 * A serialiser over one register with one object whose `bsn` is field-encrypted.
	 */
	private function serialiser(): InstanceSetSerialiser {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('dossiers');
		$mapper = $this->createMock(RegisterMapperInterface::class);
		$mapper->method('findAll')->willReturn([$register]);

		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(static fn (string $plain): string => 'c:'.base64_encode($plain));
		$crypto->method('decrypt')->willReturnCallback(static fn (string $cipher): string => (string)base64_decode(substr($cipher, 2)));
		$fields = new FieldEncryptionHandler($crypto, new NullLogger());

		$handler = $this->createMock(ExportHandler::class);
		$handler->method('exportConfig')->willReturn(
			[
				'openapi'    => '3.0.0',
				'components' => [
					'objects' => [
						['@self' => ['register' => 'dossiers', 'schema' => 'dossier', 'id' => 'u-1'], 'title' => self::TITLE, 'bsn' => $fields->encryptValue('123456782')],
					],
				],
			]
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getAllValues')->willReturn([]);
		$filter = new InstanceSecretFilter();

		$readers = new InstanceSetObjectReaders(fields: $fields);

		return new InstanceSetSerialiser($mapper, $handler, new InstanceAppConfigReader($appConfig, $filter), $readers);
	}
}
