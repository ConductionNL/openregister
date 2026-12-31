<?php

/**
 * A real CredentialBrokerService over synthetic credentials, for HMAC verification tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialHmacVerifier;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * Builds the broker with the reviewed provider catalogue, a mocked object store and vault,
 * and a logger that keeps every line so a test can assert the secret never appears.
 */
final class HmacBrokerFixture {

	/**
	 * A personal inject-only credential owned by alice, allowed for openregister; holds SECRET.
	 */
	public const PLAIN = '11111111-1111-1111-1111-111111111111';

	/**
	 * A personal inject-only credential owned by alice, allowed for openregister; holds a JSON object of two secrets.
	 */
	public const SEVERAL = '44444444-4444-4444-4444-444444444444';

	/**
	 * A personal inject-only credential owned by alice, allowed for openregister; holds a document with a webhookSecret member.
	 */
	public const DOCUMENT = '55555555-5555-5555-5555-555555555555';

	/**
	 * A personal inject-only credential owned by alice, allowed only for another app.
	 */
	public const OTHER_APP = '22222222-2222-2222-2222-222222222222';

	/**
	 * A host-locked proxy credential owned by alice, allowed for openregister.
	 */
	public const PROXY = '33333333-3333-3333-3333-333333333333';

	/**
	 * Bob's credential, named like {@see PLAIN}.
	 */
	public const BOBS = '66666666-6666-6666-6666-666666666666';

	/**
	 * A personal inject-only credential owned by alice, allowed for openregister, with no secret stored.
	 */
	public const UNSTORED = '77777777-7777-7777-7777-777777777777';

	/**
	 * The name {@see PLAIN} and {@see BOBS} share.
	 */
	public const PLAIN_NAME = 'hook-signing-secret';

	/**
	 * The name {@see SEVERAL} and {@see DOCUMENT}, both Alice's, share.
	 */
	public const TWIN_NAME = 'twin-secret';

	/**
	 * The synthetic shared secret.
	 */
	public const SECRET = 'whsec-not-a-real-secret-4711';

	/**
	 * The two synthetic secrets of SEVERAL.
	 */
	public const SEVERAL_SECRETS = ['first' => 'several-first-0815', 'second' => 'several-second-0815'];

	/**
	 * Every log line, message and context.
	 *
	 * @var list<string>
	 */
	public array $logged = [];

	/**
	 * Build the broker.
	 *
	 * @param TestCase    $test       The test that owns the mocks.
	 * @param string|null $sessionUid The signed-in user, if any.
	 *
	 * @return CredentialBrokerService
	 */
	public function broker(TestCase $test, ?string $sessionUid = null): CredentialBrokerService {
		$logger = $this->logger();

		$credentials = [
			self::PLAIN     => ['name' => self::PLAIN_NAME, 'provider' => 'generic-apikey', 'owner' => 'alice', 'allowedApps' => ['openregister']],
			self::SEVERAL   => ['name' => self::TWIN_NAME, 'provider' => 'generic-apikey', 'owner' => 'alice', 'allowedApps' => ['openregister']],
			self::DOCUMENT  => ['name' => self::TWIN_NAME, 'provider' => 'generic-apikey', 'owner' => 'alice', 'allowedApps' => ['openregister']],
			self::OTHER_APP => ['name' => 'other-app-secret', 'provider' => 'generic-apikey', 'owner' => 'alice', 'allowedApps' => ['another-app']],
			self::PROXY     => ['name' => 'proxy-secret', 'provider' => 'doffin', 'owner' => 'alice', 'allowedApps' => ['openregister']],
			self::BOBS      => ['name' => self::PLAIN_NAME, 'provider' => 'generic-apikey', 'owner' => 'bob', 'allowedApps' => ['openregister']],
			self::UNSTORED  => ['name' => 'unstored-secret', 'provider' => 'generic-apikey', 'owner' => 'alice', 'allowedApps' => ['openregister']],
		];

		$objects = (new \PHPUnit\Framework\MockObject\MockBuilder($test, ObjectService::class))->disableOriginalConstructor()->getMock();
		$objects->method('find')->willReturnCallback(
			static function (...$args) use ($credentials): ObjectEntity {
				$id = (string)($args['id'] ?? $args[0]);
				if (isset($credentials[$id]) === false) {
					throw new RuntimeException('not found');
				}

				$entity = new ObjectEntity();
				$entity->setUuid($id);
				$entity->setOwner($credentials[$id]['owner']);
				$entity->setObject($credentials[$id]);
				return $entity;
			}
		);
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			static function (...$args) use ($credentials): array {
				$found = [];
				foreach ($credentials as $id => $credential) {
					if ($credential['name'] === (($args['filters'] ?? $args[1] ?? [])['name'] ?? null)) {
						$entity = new ObjectEntity();
						$entity->setUuid($id);
						$entity->setOwner($credential['owner']);
						$entity->setObject($credential);
						$found[] = $entity;
					}
				}

				return $found;
			}
		);

		$store = (new \PHPUnit\Framework\MockObject\MockBuilder($test, CredentialStore::class))->disableOriginalConstructor()->getMock();
		$store->method('get')->willReturnCallback(
			static fn (string $id): ?string => match ($id) {
				self::UNSTORED => null,
				self::SEVERAL => (string)json_encode(self::SEVERAL_SECRETS),
				self::DOCUMENT => (string)json_encode(['appId' => '1', 'privateKeyPem' => 'PEM-KEY-MATERIAL', 'webhookSecret' => self::SECRET]),
				default => self::SECRET,
			}
		);

		$user = null;
		if ($sessionUid !== null) {
			$user = (new \PHPUnit\Framework\MockObject\MockBuilder($test, IUser::class))->disableOriginalConstructor()->getMock();
			$user->method('getUID')->willReturn($sessionUid);
		}

		$session = (new \PHPUnit\Framework\MockObject\MockBuilder($test, IUserSession::class))->disableOriginalConstructor()->getMock();
		$session->method('getUser')->willReturn($user);

		$appManager = (new \PHPUnit\Framework\MockObject\MockBuilder($test, IAppManager::class))->disableOriginalConstructor()->getMock();
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 4));

		return new CredentialBrokerService(
			sources: new CredentialSources(
				objectService: $objects,
				credentialStore: $store,
				catalogue: new ProviderCatalogue($appManager, $logger)
			),
			principals: new CredentialPrincipals(
				userSession: $session,
				organisationService: (new \PHPUnit\Framework\MockObject\MockBuilder($test, OrganisationService::class))->disableOriginalConstructor()->getMock()
			),
			outbound: new CredentialOutbound(
				clientService: (new \PHPUnit\Framework\MockObject\MockBuilder($test, IClientService::class))->disableOriginalConstructor()->getMock(),
				logger: $logger
			)
		);
	}//end broker()

	/**
	 * Build the HMAC verifier over the fixture's broker, logging into the same lines.
	 *
	 * @param TestCase    $test       The test that owns the mocks.
	 * @param string|null $sessionUid The signed-in user, if any.
	 *
	 * @return CredentialHmacVerifier
	 */
	public function verifier(TestCase $test, ?string $sessionUid = null): CredentialHmacVerifier {
		return new CredentialHmacVerifier(broker: $this->broker(test: $test, sessionUid: $sessionUid), logger: $this->logger());
	}//end verifier()

	/**
	 * A logger that keeps every line in {@see $logged}.
	 *
	 * @return AbstractLogger
	 */
	private function logger(): AbstractLogger {
		return new class($this) extends AbstractLogger {
			public function __construct(private readonly HmacBrokerFixture $fixture) {
			}

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->fixture->logged[] = $message . ' ' . json_encode($context);
			}
		};
	}//end logger()
}//end class
