<?php

/**
 * Tests for reading and checking a stored GitHub App credential document.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\GitHubAppCredentialDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for GitHubAppCredentialDocument.
 */
class GitHubAppCredentialDocumentTest extends TestCase {

	private const KEY = "-----BEGIN PRIVATE KEY-----\nabc\n-----END PRIVATE KEY-----";

	/**
	 * A stored document with the given overrides.
	 *
	 * @param array $overrides Fields to replace or add.
	 *
	 * @return string The JSON document.
	 */
	private static function document(array $overrides = []): string {
		return (string) json_encode(
			array_merge(
				[
					'appId'          => '123456',
					'installationId' => '7890',
					'privateKey'     => self::KEY,
					'repositories'   => ['hydra'],
					'permissions'    => ['contents' => 'read'],
				],
				$overrides
			)
		);
	}//end document()

	/**
	 * A valid document parses into trimmed ids, unique repositories and its permissions.
	 *
	 * @return void
	 */
	public function testAValidDocumentParses(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$parsed = (new GitHubAppCredentialDocument(logger: $logger))->parse(
			document: self::document(['appId' => ' 12.34 ', 'installationId' => ' 7890 ', 'repositories' => ['a', 'b', 'a'], 'permissions' => ['contents' => 'read', 'issues' => 'write']]),
			credentialId: 'cred-1'
		);

		$this->assertSame(
			[
				'appId'          => '12.34',
				'installationId' => '7890',
				'privateKey'     => self::KEY,
				'repositories'   => ['a', 'b'],
				'permissions'    => ['contents' => 'read', 'issues' => 'write'],
			],
			$parsed
		);
	}//end testAValidDocumentParses()

	/**
	 * Documents that are refused, with the reason logged.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusedDocuments(): array {
		return [
			'not JSON'                => ['nope', 'the stored document is not JSON'],
			'no app id'               => [self::document(['appId' => '']), 'appId is missing'],
			'app id with a slash'     => [self::document(['appId' => '12/3']), 'appId is missing'],
			'installation id letters' => [self::document(['installationId' => '78a']), 'installationId must be numeric'],
			'no PEM key'              => [self::document(['privateKey' => 'secret']), 'privateKey is not a PEM private key'],
			'no repositories'         => [self::document(['repositories' => []]), 'repositories must name at least one repository'],
			'repository with a slash' => [self::document(['repositories' => ['org/repo']]), 'repositories holds an entry that is not a repository name'],
			'permissions as a list'   => [self::document(['permissions' => ['contents']]), 'permissions must name at least one permission'],
			'workflows permission'    => [self::document(['permissions' => ['workflows' => 'read']]), 'the workflows permission is never minted'],
			'admin level'             => [self::document(['permissions' => ['contents' => 'admin']]), 'permissions holds an entry that is not name => read|write'],
			'upper-case permission'   => [self::document(['permissions' => ['Contents' => 'read']]), 'permissions holds an entry that is not name => read|write'],
		];
	}//end refusedDocuments()

	/**
	 * A bad document is refused with a generic message, and only the reason and credential are logged.
	 *
	 * @param string $document The stored document.
	 * @param string $reason   The logged reason.
	 *
	 * @return void
	 */
	#[DataProvider('refusedDocuments')]
	public function testABadDocumentIsRefused(string $document, string $reason): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with('[GitHubAppInstallationTokens] refused: ' . $reason, ['credential' => 'cred-9']);

		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('Request not permitted');

		(new GitHubAppCredentialDocument(logger: $logger))->parse(document: $document, credentialId: 'cred-9');
	}//end testABadDocumentIsRefused()
}//end class
