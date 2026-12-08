<?php

/**
 * Unit tests for CredentialShareGrantMigration.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sharing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Sharing\CredentialShareGrantMigration;
use OCA\OpenRegister\Service\Rbac\GrantRequest;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A credential's share list becomes `use` grants, idempotently, and a rollback takes back only those.
 */
class CredentialShareGrantMigrationTest extends TestCase {
	/** @var ObjectSharingServiceInterface&MockObject */
	private ObjectSharingServiceInterface $sharing;

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	/** @var IUserManager&MockObject */
	private IUserManager $users;

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $objects;

	private CredentialShareGrantMigration $migration;

	protected function setUp(): void {
		$this->sharing = $this->createMock(ObjectSharingServiceInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->users = $this->createMock(IUserManager::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);

		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$this->users->method('get')->willReturnCallback(static fn (string $uid) => ($uid === 'bob' ? $bob : null));

		$this->migration = new CredentialShareGrantMigration(
			objects: $this->objects,
			sharing: $this->sharing,
			session: $this->session,
			users: $this->users
		);
	}

	private function credential(array $sharedWith, string $owner = 'bob'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('cred-1');
		$entity->setOwner($owner);
		$entity->setObject(['provider' => 'github', 'sharedWith' => $sharedWith]);

		return $entity;
	}

	public function testDryRunGrantsNothingAndSaysWhatItWould(): void {
		$this->sharing->method('listGrants')->willReturn([]);
		$this->sharing->expects($this->never())->method('grantWithTerms');

		$lines = $this->migration->migrate(
			credential: $this->credential(sharedWith: [['type' => 'user', 'id' => 'alice'], ['type' => 'group', 'id' => 'finance']]),
			apply: false
		);

		$this->assertSame(
			[['principal' => 'user:alice', 'outcome' => 'would grant use'], ['principal' => 'group:finance', 'outcome' => 'would grant use']],
			$lines
		);
	}

	public function testApplyGrantsUseWithTheMigrationNoteAsTheOwner(): void {
		$this->sharing->method('listGrants')->willReturn([]);
		$requests = [];
		$this->sharing->expects($this->exactly(2))->method('grantWithTerms')->willReturnCallback(
			function (ObjectEntity $object, GrantRequest $request) use (&$requests): array {
				$requests[] = $request;
				return [];
			}
		);
		$acting = [];
		$this->session->method('setVolatileActiveUser')->willReturnCallback(
			static function (?IUser $user) use (&$acting): void {
				$acting[] = $user?->getUID();
			}
		);

		$lines = $this->migration->migrate(
			credential: $this->credential(sharedWith: [['type' => 'user', 'id' => 'alice'], ['type' => 'group', 'id' => 'finance']]),
			apply: true
		);

		$this->assertSame(['granted use', 'granted use'], array_column($lines, 'outcome'));
		$this->assertSame(['user', 'group'], array_map(static fn (GrantRequest $r) => $r->type, $requests));
		$this->assertSame(['alice', 'finance'], array_map(static fn (GrantRequest $r) => $r->shareWith, $requests));
		foreach ($requests as $request) {
			$this->assertSame(['use'], $request->terms->verbs);
			$this->assertSame(1, $request->terms->permissions);
			$this->assertSame(CredentialShareGrantMigration::NOTE, $request->terms->note);
		}

		// Acted as the owner, then put the previous (no) user back.
		$this->assertSame(['bob', null], $acting);
	}

	public function testASecondRunWritesNothing(): void {
		$this->sharing->method('listGrants')->willReturn(
			[['id' => 'ocinternal:7', 'type' => 'user', 'sharedWith' => 'alice', 'inherited' => false]]
		);
		$this->sharing->expects($this->never())->method('grantWithTerms');

		$lines = $this->migration->migrate(credential: $this->credential(sharedWith: [['type' => 'user', 'id' => 'alice']]), apply: true);

		$this->assertSame('present: a grant to this principal exists', $lines[0]['outcome']);
	}

	public function testAnInheritedGrantDoesNotCountAsPresent(): void {
		$this->sharing->method('listGrants')->willReturn(
			[['id' => 'ocinternal:9', 'type' => 'user', 'sharedWith' => 'alice', 'inherited' => true]]
		);
		$this->sharing->expects($this->once())->method('grantWithTerms')->willReturn([]);

		$lines = $this->migration->migrate(credential: $this->credential(sharedWith: [['type' => 'user', 'id' => 'alice']]), apply: true);

		$this->assertSame('granted use', $lines[0]['outcome']);
	}

	public function testTheOwnerAndMalformedEntriesGetNoGrant(): void {
		$this->sharing->method('listGrants')->willReturn([]);
		$this->sharing->expects($this->never())->method('grantWithTerms');

		$lines = $this->migration->migrate(
			credential: $this->credential(sharedWith: [['type' => 'user', 'id' => 'bob'], ['type' => 'robot', 'id' => 'x'], ['type' => 'user', 'id' => ' ']]),
			apply: true
		);

		$this->assertSame([['principal' => 'user:bob', 'outcome' => 'skipped: names the owner']], $lines);
	}

	public function testACredentialWithoutAnOwnerAccountIsSkippedWhole(): void {
		$this->sharing->expects($this->never())->method('listGrants');
		$this->session->expects($this->never())->method('setVolatileActiveUser');

		$lines = $this->migration->migrate(credential: $this->credential(sharedWith: [['type' => 'user', 'id' => 'alice']], owner: 'gone'), apply: true);

		$this->assertSame('skipped: the credential has no owner account to grant as', $lines[0]['outcome']);
	}

	public function testAFailedGrantIsReportedAndTheRestContinue(): void {
		$this->sharing->method('listGrants')->willReturn([]);
		$this->sharing->method('grantWithTerms')->willReturnCallback(
			static function (ObjectEntity $object, GrantRequest $request): array {
				if ($request->shareWith === 'alice') {
					throw new RuntimeException('no such user');
				}
				return [];
			}
		);

		$lines = $this->migration->migrate(
			credential: $this->credential(sharedWith: [['type' => 'user', 'id' => 'alice'], ['type' => 'group', 'id' => 'finance']]),
			apply: true
		);

		$this->assertSame(['failed: no such user', 'granted use'], array_column($lines, 'outcome'));
	}

	public function testRollbackRevokesOnlyTheGrantsTheMigrationMade(): void {
		$this->sharing->method('listGrants')->willReturn(
			[
				['id' => 'ocinternal:7', 'type' => 'user', 'sharedWith' => 'alice', 'note' => CredentialShareGrantMigration::NOTE],
				['id' => 'ocinternal:8', 'type' => 'user', 'sharedWith' => 'carol', 'note' => 'by hand'],
				['id' => 'ocinternal:9', 'type' => 'group', 'sharedWith' => 'finance', 'note' => null],
			]
		);
		$this->sharing->expects($this->once())->method('revoke')->with($this->anything(), 'ocinternal:7');

		$lines = $this->migration->rollBack(credential: $this->credential(sharedWith: []), apply: true);

		$this->assertSame([['principal' => 'user:alice', 'outcome' => 'revoked']], $lines);
	}

	public function testRollbackDryRunRevokesNothing(): void {
		$this->sharing->method('listGrants')->willReturn(
			[['id' => 'ocinternal:7', 'type' => 'user', 'sharedWith' => 'alice', 'note' => CredentialShareGrantMigration::NOTE]]
		);
		$this->sharing->expects($this->never())->method('revoke');

		$lines = $this->migration->rollBack(credential: $this->credential(sharedWith: []), apply: false);

		$this->assertSame('would revoke', $lines[0]['outcome']);
	}

	public function testItRefusesWhileSomebodyIsSignedIn(): void {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$this->session->method('getUser')->willReturn($alice);

		$this->assertStringContainsString('"alice" is signed in', $this->migration->refusal());
	}

	public function testCredentialsReadsTheBrokerSchemaUnfiltered(): void {
		$credential = $this->credential(sharedWith: []);
		$this->objects->expects($this->once())->method('searchObjectsBySlug')->with(
			$this->callback(static fn ($target) => $target->register === 'credential-broker' && $target->schema === 'brokeredcredential'),
			['_limit' => false],
			false,
			false
		)->willReturn([$credential, ['not' => 'an entity']]);

		$this->assertSame([$credential], $this->migration->credentials());
	}

	public function testTheSlugsAreTheBrokers(): void {
		$this->assertSame(\OCA\OpenRegister\Service\Credential\CredentialBrokerService::REGISTER, CredentialShareGrantMigration::REGISTER);
		$this->assertSame(\OCA\OpenRegister\Service\Credential\CredentialBrokerService::SCHEMA, CredentialShareGrantMigration::SCHEMA);
	}
}
