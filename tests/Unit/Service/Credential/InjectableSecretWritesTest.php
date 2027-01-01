<?php

/**
 * Unit tests for InjectableSecretWrites, the broker's writes to an admitted credential.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialFieldChanges;
use OCA\OpenRegister\Service\Credential\CredentialFieldConflictException;
use OCA\OpenRegister\Service\Credential\CredentialSlot;
use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use OCA\OpenRegister\Service\Credential\InjectableSecretWriter;
use OCA\OpenRegister\Service\Credential\InjectableSecretWrites;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

/**
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
 */
final class InjectableSecretWritesTest extends TestCase {

	/**
	 * Every logged line with its level and context.
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	/**
	 * A logger that records every line as "level message context".
	 *
	 * @return LoggerInterface
	 */
	private function logger(): LoggerInterface {
		$logged = &$this->logged;

		return new class($logged) extends AbstractLogger {
			/**
			 * @param list<string> $logged
			 */
			public function __construct(private array &$logged) {
			}

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->logged[] = $level . ' ' . $message . ' ' . json_encode($context);
			}
		};
	}

	/**
	 * A personal credential owned by alice, owner held under `@self`.
	 *
	 * @return array<string, mixed>
	 */
	private static function personal(): array {
		return ['scope' => 'personal', '@self' => ['owner' => 'alice']];
	}

	public function testARewriteWritesUnderTheCredentialsScopeAndOwner(): void {
		$writer = $this->createMock(InjectableSecretWriter::class);
		$writer->expects($this->once())->method('write')->with('cred-1', 'new-token', 'personal', 'alice');

		(new InjectableSecretWrites(writer: $writer, logger: $this->logger()))->rewrite(
			write: ['slot' => InjectableSecretWrites::slotOf(uuid: 'cred-1', data: self::personal()), 'plain' => true, 'appId' => 'integriq'],
			secret: 'new-token'
		);

		$this->assertSame(['info [CredentialBroker] secret rewritten in place by integriq: cred-1 []'], $this->logged);
	}

	public function testAnOrganisationRewriteKeepsTheOrganisationScope(): void {
		$writer = $this->createMock(InjectableSecretWriter::class);
		$writer->expects($this->once())->method('write')->with('cred-2', 's', 'organisation', 'bob');

		(new InjectableSecretWrites(writer: $writer, logger: $this->logger()))->rewrite(
			write: ['slot' => InjectableSecretWrites::slotOf(uuid: 'cred-2', data: ['scope' => 'organisation', 'owner' => 'bob']), 'plain' => true, 'appId' => 'integriq'],
			secret: 's'
		);
	}

	public function testARewriteOfAnythingButAPlainSecretIsRefusedAndNothingIsWritten(): void {
		$writer = $this->createMock(InjectableSecretWriter::class);
		$writer->expects($this->never())->method('write');

		try {
			(new InjectableSecretWrites(writer: $writer, logger: $this->logger()))->rewrite(
				write: ['slot' => InjectableSecretWrites::slotOf(uuid: 'cred-1', data: self::personal()), 'plain' => false, 'appId' => 'integriq'],
				secret: 'never-logged'
			);
			$this->fail('A rewrite of a credential that is not a plain secret must be refused.');
		} catch (CredentialAccessDeniedException $e) {
			$this->assertSame('Request not permitted', $e->getMessage());
		}

		$this->assertCount(1, $this->logged);
		$this->assertStringContainsString('warning [CredentialBrokerService] request denied: only a plain inject-only secret', $this->logged[0]);
		$this->assertStringNotContainsString('never-logged', $this->logged[0]);
	}

	public function testWithoutAWriterARewriteIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);

		(new InjectableSecretWrites(writer: null, logger: $this->logger()))->rewrite(
			write: ['slot' => InjectableSecretWrites::slotOf(uuid: 'cred-1', data: self::personal()), 'plain' => true, 'appId' => 'integriq'],
			secret: 's'
		);
	}

	public function testTheSlotReadsScopeAndOwnerFromTheCredentialsData(): void {
		$personal = InjectableSecretWrites::slotOf(uuid: 'cred-1', data: self::personal());
		$this->assertSame(['cred-1', 'personal', 'alice'], [$personal->uuid, $personal->scope, $personal->owner]);

		$organisation = InjectableSecretWrites::slotOf(uuid: 'cred-2', data: ['scope' => 'organisation', 'owner' => 'bob', '@self' => ['owner' => 'eve']]);
		$this->assertSame(['organisation', 'bob'], [$organisation->scope, $organisation->owner]);

		$bare = InjectableSecretWrites::slotOf(uuid: 'cred-3', data: ['scope' => 'unknown']);
		$this->assertSame(['personal', ''], [$bare->scope, $bare->owner]);
	}

	public function testAFieldUpdateGoesToTheWriterWithTheCredentialsSlot(): void {
		$changes = new CredentialFieldChanges(set: ['installationId' => 42]);
		$read    = static fn (): ?string => '{"a":1}';
		$writer  = $this->createMock(InjectableSecretWriter::class);
		$writer->expects($this->once())->method('updateFields')
			->with(
				$this->callback(static fn (CredentialSlot $slot): bool => $slot->uuid === 'cred-1' && $slot->scope === 'personal' && $slot->owner === 'alice'),
				$this->identicalTo($changes),
				$this->identicalTo($read)
			)
			->willReturn('v2');

		$version = (new InjectableSecretWrites(writer: $writer, logger: $this->logger()))->updateFields(
			write: ['slot' => InjectableSecretWrites::slotOf(uuid: 'cred-1', data: self::personal()), 'heldHere' => true, 'read' => $read],
			changes: $changes
		);

		$this->assertSame('v2', $version);
	}

	public function testAFieldUpdateOfACredentialNotHeldHereIsRefused(): void {
		$writer = $this->createMock(InjectableSecretWriter::class);
		$writer->expects($this->never())->method('updateFields');

		$this->expectException(CredentialAccessDeniedException::class);

		(new InjectableSecretWrites(writer: $writer, logger: $this->logger()))->updateFields(
			write: ['slot' => InjectableSecretWrites::slotOf(uuid: 'cred-1', data: self::personal()), 'heldHere' => false, 'read' => static fn (): ?string => null],
			changes: new CredentialFieldChanges(set: ['a' => 1])
		);
	}

	public function testTheAuditLineNamesTheFieldsAndTheResultButNoValue(): void {
		$writes = new InjectableSecretWrites(writer: null, logger: $this->logger());

		$version = $writes->audited(
			request: new InjectableSecretRequest(credentialId: 'cred-1', appId: 'integriq', actingUserId: 'alice'),
			changes: new CredentialFieldChanges(set: ['webhookSecret' => 'hidden-value'], unset: ['old']),
			update: static fn (): string => 'v3'
		);

		$this->assertSame('v3', $version);
		$this->assertCount(1, $this->logged);
		$line = $this->logged[0];
		$this->assertStringStartsWith('info [CredentialBroker] credential fields updated', $line);
		$this->assertStringContainsString('"credential":"cred-1"', $line);
		$this->assertStringContainsString('"app":"integriq"', $line);
		$this->assertStringContainsString('"actingUser":"alice"', $line);
		$this->assertStringContainsString('"set":["webhookSecret"]', $line);
		$this->assertStringContainsString('"unset":["old"]', $line);
		$this->assertStringContainsString('"result":"updated"', $line);
		$this->assertStringNotContainsString('hidden-value', $line);
	}

	public function testARefusedUpdateIsAuditedWithItsExceptionAndRethrown(): void {
		$writes = new InjectableSecretWrites(writer: null, logger: $this->logger());

		try {
			$writes->audited(
				request: new InjectableSecretRequest(credentialId: 'cred-1', appId: 'integriq'),
				changes: new CredentialFieldChanges(unset: ['old']),
				update: static fn (): string => throw new CredentialFieldConflictException(message: 'busy')
			);
			$this->fail('The update\'s exception must reach the caller.');
		} catch (CredentialFieldConflictException $e) {
			$this->assertSame('busy', $e->getMessage());
		}

		$this->assertCount(1, $this->logged);
		$this->assertStringContainsString(
			'"result":' . json_encode('refused: ' . CredentialFieldConflictException::class),
			$this->logged[0]
		);
	}
}
