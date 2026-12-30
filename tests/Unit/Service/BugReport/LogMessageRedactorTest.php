<?php

/**
 * Tests for LogMessageRedactor.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\BugReport
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BugReport;

use OCA\OpenRegister\Service\BugReport\LogMessageRedactor;
use OCA\OpenRegister\Service\BugReport\RedactionTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LogMessageRedactor::class)]
#[UsesClass(RedactionTerms::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class LogMessageRedactorTest extends TestCase {

	/**
	 * Redact with the terms of a server whose data directory is /var/www/data.
	 *
	 * @param string       $message The message
	 * @param list<string> $names   The names to redact
	 *
	 * @return string The redacted message
	 */
	private function redact(string $message, array $names = []): string {
		return (new LogMessageRedactor())->redact(
			message: $message,
			terms: new RedactionTerms(names: $names, dataDirectory: '/var/www/data/')
		);
	}//end redact()

	/**
	 * Messages and the text the redaction must leave in place of the secret.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function secretMessages(): array {
		return [
			'password query'       => ['login failed password=hunter2 for x', 'login failed password=[redacted] for x'],
			'token json'           => ['payload {"access_token":"abc def"}', 'payload {"access_token":[redacted]}'],
			'secret colon'         => ['client_secret: s3cr3tvalue', 'client_secret: [redacted]'],
			'api key'              => ['api-key=XYZ123', 'api-key=[redacted]'],
			'authorization header' => ['Authorization: Bearer abc.def.ghi', 'Authorization: [redacted]'],
			'bare bearer'          => ['sent Bearer abcdefghijkl to remote', 'sent Bearer [redacted] to remote'],
			'email'                => ['mail to jan.jansen@example.nl failed', 'mail to [email] failed'],
			'ipv4'                 => ['blocked 192.168.1.20 now', 'blocked [ip] now'],
			'ipv6'                 => ['from 2001:db8::1 now', 'from [ip] now'],
			'data path'            => ['cannot open /var/www/data/alice/files/a.pdf here', 'cannot open [datadir] here'],
			'hex'                  => ['hash '.str_repeat('ab12', 10).' end', 'hash [hex] end'],
			'base64'               => ['key '.str_repeat('Ab1+', 12).'== end', 'key [token] end'],
		];
	}//end secretMessages()

	/**
	 * Each kind of secret is replaced by its placeholder.
	 *
	 * @param string $message  The raw message
	 * @param string $expected The redacted message
	 *
	 * @return void
	 */
	#[DataProvider('secretMessages')]
	public function testRedactReplacesEachKindOfSecret(string $message, string $expected): void {
		$this->assertSame(expected: $expected, actual: $this->redact(message: $message));
	}//end testRedactReplacesEachKindOfSecret()

	/**
	 * User ids and display names are replaced as whole words, case-insensitively.
	 *
	 * @return void
	 */
	public function testRedactReplacesUserIdsAndDisplayNames(): void {
		$result = $this->redact(message: 'User Alice (Alice Smith) shared with ALICE2 and alice', names: ['alice', 'Alice Smith']);

		$this->assertSame(expected: 'User [user] ([user]) shared with ALICE2 and [user]', actual: $result);
	}//end testRedactReplacesUserIdsAndDisplayNames()

	/**
	 * The spec's example line comes out as the spec says.
	 *
	 * @return void
	 */
	public function testRedactTheSpecExampleLine(): void {
		$result = $this->redact(
			message: 'alice (Alice Admin) login from 10.0.0.1 password=hunter2 mail alice@example.nl file /var/www/data/alice/files/a.pdf',
			names: ['alice', 'Alice Admin']
		);

		$this->assertSame(expected: '[user] ([user]) login from [ip] password=[redacted] mail [email] file [datadir]', actual: $result);
	}//end testRedactTheSpecExampleLine()

	/**
	 * Plain text, versions, times and UUIDs stay readable.
	 *
	 * @return void
	 */
	public function testRedactLeavesOrdinaryTextAlone(): void {
		$message = 'App openregister 1.2.3.4.5 at 12:34:56 object 550e8400-e29b-41d4-a716-446655440000 failed';

		$this->assertSame(expected: $message, actual: $this->redact(message: $message, names: ['x']));
	}//end testRedactLeavesOrdinaryTextAlone()

	/**
	 * A message that is not valid UTF-8 is scrubbed, not dropped or returned raw.
	 *
	 * @return void
	 */
	public function testRedactScrubsInvalidUtf8(): void {
		$result = $this->redact(message: "bad \xC3\x28 byte for bob", names: ['bob']);

		$this->assertSame(expected: 'bad ?( byte for [user]', actual: $result);
	}//end testRedactScrubsInvalidUtf8()

	/**
	 * Without a data directory no path is touched.
	 *
	 * @return void
	 */
	public function testRedactWithoutDataDirectoryKeepsPaths(): void {
		$result = (new LogMessageRedactor())->redact(
			message: 'open /srv/app/file.txt',
			terms: new RedactionTerms(names: [], dataDirectory: '')
		);

		$this->assertSame(expected: 'open /srv/app/file.txt', actual: $result);
	}//end testRedactWithoutDataDirectoryKeepsPaths()
}//end class
