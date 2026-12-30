<?php

/**
 * Direct tests for GitHubRepoReader::blobPaths: the file paths of a repository's tree.
 *
 * Only blobs count (folders and submodules are left out), the tree is read
 * recursively at the read's ref (HEAD when none), and an unreadable or
 * malformed tree answers null rather than an empty list, so a caller can tell
 * "no files" from "could not read".
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\GitHubArchiveExtractor;
use OCA\OpenRegister\Service\Config\GitHubRepoRead;
use OCA\OpenRegister\Service\Config\GitHubRepoReader;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversMethod(\OCA\OpenRegister\Service\Config\GitHubRepoReader::class, 'blobPaths')]
#[UsesClass(\OCA\OpenRegister\Service\Config\BrokerIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigTransport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\GitHubApiBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\GitHubArchiveExtractor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\GitHubRepoRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\GitHubRepoReader::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class GitHubRepoReaderBlobPathsTest extends TestCase {

	/**
	 * The URLs the anonymous client was asked for.
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	/**
	 * A reader whose anonymous client answers per URL; others are unreachable.
	 *
	 * @param array<string, array{0: int, 1: string}> $answers URL => [status, body].
	 *
	 * @return GitHubRepoReader
	 */
	private function reader(array $answers): GitHubRepoReader {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(
			function (string $url) use ($answers): IResponse {
				$this->asked[] = $url;
				if (isset($answers[$url]) === false) {
					throw new RuntimeException('unreachable');
				}

				$response = $this->createMock(IResponse::class);
				$response->method('getStatusCode')->willReturn($answers[$url][0]);
				$response->method('getBody')->willReturn($answers[$url][1]);
				return $response;
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$transport = new FederatedConfigTransport($this->createMock(CredentialBrokerService::class), $this->createMock(BundleSigner::class), $clients);

		return new GitHubRepoReader(transport: $transport, extractor: new GitHubArchiveExtractor(), logger: new NullLogger());
	}//end reader()

	/**
	 * Only blobs are listed, in tree order; folders and submodules are left out.
	 *
	 * @return void
	 */
	public function testOnlyBlobsAreListedInTreeOrder(): void {
		$tree = (string)json_encode(['tree' => [
			['type' => 'blob', 'path' => 'README.md'],
			['type' => 'tree', 'path' => 'schemas'],
			['type' => 'blob', 'path' => 'schemas/zaak.json'],
			['type' => 'commit', 'path' => 'vendored'],
			['type' => 'blob', 'path' => 'schemas/besluit.json'],
		]]);
		$reader = $this->reader(['https://api.github.com/repos/acme/pack/git/trees/v2?recursive=1' => [200, $tree]]);

		$paths = $reader->blobPaths(GitHubRepoRead::of(repo: 'acme/pack', ref: 'v2'));

		$this->assertSame(['README.md', 'schemas/zaak.json', 'schemas/besluit.json'], $paths);
		$this->assertSame(['https://api.github.com/repos/acme/pack/git/trees/v2?recursive=1'], $this->asked);
	}//end testOnlyBlobsAreListedInTreeOrder()

	/**
	 * Without a ref the tree is read at HEAD.
	 *
	 * @return void
	 */
	public function testWithoutARefTheTreeIsReadAtHead(): void {
		$tree = (string)json_encode(['tree' => [['type' => 'blob', 'path' => 'a.md']]]);
		$reader = $this->reader(['https://api.github.com/repos/acme/pack/git/trees/HEAD?recursive=1' => [200, $tree]]);

		$this->assertSame(['a.md'], $reader->blobPaths(GitHubRepoRead::of(repo: 'acme/pack')));
	}//end testWithoutARefTheTreeIsReadAtHead()

	/**
	 * Entries that are not well-formed blobs are skipped, not fatal.
	 *
	 * @return void
	 */
	public function testMalformedEntriesAreSkipped(): void {
		$tree = (string)json_encode(['tree' => [
			'not-an-entry',
			['type' => 'blob'],
			['type' => 'blob', 'path' => 42],
			['path' => 'no-type.md'],
			['type' => 'blob', 'path' => 'kept.md'],
		]]);
		$reader = $this->reader(['https://api.github.com/repos/acme/pack/git/trees/HEAD?recursive=1' => [200, $tree]]);

		$this->assertSame(['kept.md'], $reader->blobPaths(GitHubRepoRead::of(repo: 'acme/pack')));
	}//end testMalformedEntriesAreSkipped()

	/**
	 * A tree with no blobs answers an empty list, not null.
	 *
	 * @return void
	 */
	public function testATreeWithoutBlobsAnswersAnEmptyList(): void {
		$tree = (string)json_encode(['tree' => [['type' => 'tree', 'path' => 'empty']]]);
		$reader = $this->reader(['https://api.github.com/repos/acme/pack/git/trees/HEAD?recursive=1' => [200, $tree]]);

		$this->assertSame([], $reader->blobPaths(GitHubRepoRead::of(repo: 'acme/pack')));
	}//end testATreeWithoutBlobsAnswersAnEmptyList()

	/**
	 * A refused read answers null, even when it carries a tree-shaped body.
	 *
	 * @return void
	 */
	public function testARefusedReadAnswersNull(): void {
		$tree = (string)json_encode(['tree' => [['type' => 'blob', 'path' => 'a.md']]]);
		$reader = $this->reader(['https://api.github.com/repos/acme/pack/git/trees/HEAD?recursive=1' => [404, $tree]]);

		$this->assertNull($reader->blobPaths(GitHubRepoRead::of(repo: 'acme/pack')));
	}//end testARefusedReadAnswersNull()

	/**
	 * An unreachable repository, a body that is not JSON, or one without a tree list answer null.
	 *
	 * @return void
	 */
	public function testAnUnreadableTreeAnswersNull(): void {
		$url = 'https://api.github.com/repos/acme/pack/git/trees/HEAD?recursive=1';
		$read = GitHubRepoRead::of(repo: 'acme/pack');

		$this->assertNull($this->reader([])->blobPaths($read));
		$this->assertNull($this->reader([$url => [200, 'not json']])->blobPaths($read));
		$this->assertNull($this->reader([$url => [200, (string)json_encode(['tree' => 'none'])]])->blobPaths($read));
		$this->assertNull($this->reader([$url => [200, (string)json_encode(['sha' => 'abc'])]])->blobPaths($read));
	}//end testAnUnreadableTreeAnswersNull()
}//end class
