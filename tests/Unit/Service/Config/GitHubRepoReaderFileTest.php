<?php

/**
 * Characterisation tests for GitHubRepoReader::file and its path matching.
 *
 * One file is read through the contents API at the read's ref; a refused,
 * malformed or non-base64 answer is null, and an unsafe path is never asked
 * for. A wanted path is an exact path or lies below a prefix ending in `/`.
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

use OCA\OpenRegister\Service\Config\BrokerIdentity;
use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\GitHubApiBase;
use OCA\OpenRegister\Service\Config\GitHubArchiveExtractor;
use OCA\OpenRegister\Service\Config\GitHubRepoRead;
use OCA\OpenRegister\Service\Config\GitHubRepoPaths;
use OCA\OpenRegister\Service\Config\GitHubFileBudget;
use OCA\OpenRegister\Service\Config\GitHubFileSelection;
use OCA\OpenRegister\Service\Config\GitHubRepoReader;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(GitHubRepoReader::class)]
#[UsesClass(GitHubRepoPaths::class)]
#[UsesClass(BrokerIdentity::class)]
#[UsesClass(FederatedConfigTransport::class)]
#[UsesClass(GitHubApiBase::class)]
#[UsesClass(GitHubArchiveExtractor::class)]
#[UsesClass(GitHubRepoRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\GitHubFileBudget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\GitHubFileSelection::class)]
final class GitHubRepoReaderFileTest extends TestCase {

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
	 * @param LoggerInterface|null                    $logger  The logger, a null logger when absent.
	 *
	 * @return GitHubRepoReader
	 */
	private function reader(array $answers, ?LoggerInterface $logger=null): GitHubRepoReader {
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

		return new GitHubRepoReader(transport: $transport, extractor: new GitHubArchiveExtractor(), logger: $logger ?? new NullLogger());
	}//end reader()

	/**
	 * A contents body carrying the given base64 text.
	 *
	 * @param string $content The `content` field.
	 *
	 * @return string
	 */
	private static function contents(string $content): string {
		return (string)json_encode(['content' => $content]);
	}//end contents()

	/**
	 * The file is read at the ref, each segment encoded, and its wrapped base64 decoded.
	 *
	 * @return void
	 */
	public function testAFileIsReadAtTheRefWithEncodedSegmentsAndWrappedBase64(): void {
		$wrapped = chunk_split(base64_encode(str_repeat('x', 100)), 20, "\r\n");
		$url     = 'https://api.github.com/repos/acme/pack/contents/my%20dir/a%2Bb.md?ref=v1.2';
		$reader  = $this->reader([$url => [200, self::contents($wrapped)]]);

		$this->assertSame(str_repeat('x', 100), $reader->file(read: GitHubRepoRead::of(repo: 'acme/pack', ref: 'v1.2'), path: '/my dir/a+b.md'));
		$this->assertSame([$url], $this->asked);
	}//end testAFileIsReadAtTheRefWithEncodedSegmentsAndWrappedBase64()

	/**
	 * Without a ref no query string is added.
	 *
	 * @return void
	 */
	public function testWithoutARefNoQueryIsAdded(): void {
		$url    = 'https://api.github.com/repos/acme/pack/contents/a.md';
		$reader = $this->reader([$url => [200, self::contents(base64_encode('A'))]]);

		$this->assertSame('A', $reader->file(read: GitHubRepoRead::of(repo: 'acme/pack'), path: 'a.md'));
	}//end testWithoutARefNoQueryIsAdded()

	/**
	 * A refused, unreachable, non-JSON, content-less, non-string or non-base64 answer is null.
	 *
	 * @return void
	 */
	public function testAnUnusableAnswerIsNull(): void {
		$base    = 'https://api.github.com/repos/acme/pack/contents/';
		$answers = [
			$base . 'refused.md'  => [404, self::contents(base64_encode('A'))],
			$base . 'html.md'     => [200, '<html>'],
			$base . 'empty.md'    => [200, '{}'],
			$base . 'number.md'   => [200, (string)json_encode(['content' => 42])],
			$base . 'notb64.md'   => [200, self::contents('!!not base64!!')],
			$base . 'list.md'     => [200, '"just a string"'],
		];
		$reader  = $this->reader($answers);
		$read    = GitHubRepoRead::of(repo: 'acme/pack');

		foreach (['refused.md', 'html.md', 'empty.md', 'number.md', 'notb64.md', 'list.md', 'unreachable.md'] as $path) {
			$this->assertNull($reader->file(read: $read, path: $path), $path);
		}
	}//end testAnUnusableAnswerIsNull()

	/**
	 * An empty file decodes to the empty string, not null.
	 *
	 * @return void
	 */
	public function testAnEmptyFileIsTheEmptyString(): void {
		$reader = $this->reader(['https://api.github.com/repos/acme/pack/contents/e.md' => [200, self::contents('')]]);

		$this->assertSame('', $reader->file(read: GitHubRepoRead::of(repo: 'acme/pack'), path: 'e.md'));
	}//end testAnEmptyFileIsTheEmptyString()

	/**
	 * Empty, NUL, backslash, `.`, `..` and empty-segment paths are never asked for.
	 *
	 * @return void
	 */
	public function testUnsafePathsAreNeverRequested(): void {
		$reader = $this->reader([]);
		$read   = GitHubRepoRead::of(repo: 'acme/pack');

		foreach (['', "a\0b", 'a\\b', './a', 'a/./b', 'a/../b', '..', 'a//b', 'a/', '/'] as $path) {
			$this->assertNull($reader->file(read: $read, path: $path), json_encode($path));
		}

		$this->assertSame([], $this->asked);
	}//end testUnsafePathsAreNeverRequested()

	/**
	 * A file-by-file read keeps exact paths and paths below a `/` prefix, never a bare-name prefix
	 * or an unsafe path, and fetches them in sorted order.
	 *
	 * @return void
	 */
	public function testFilesMatchExactPathsAndSlashPrefixesOnly(): void {
		$tree   = (string)json_encode(['tree' => [
			['type' => 'blob', 'path' => 'schemas/zaak.json'],
			['type' => 'blob', 'path' => 'schemas-old/zaak.json'],
			['type' => 'blob', 'path' => 'README.md'],
			['type' => 'blob', 'path' => 'README.md.bak'],
			['type' => 'blob', 'path' => 'schemas/../x.json'],
		]]);
		$base   = 'https://api.github.com/repos/acme/pack/';
		$reader = $this->reader([
			$base . 'git/trees/HEAD?recursive=1'      => [200, $tree],
			$base . 'contents/schemas/zaak.json'      => [200, self::contents(base64_encode('Z'))],
			$base . 'contents/README.md'              => [200, self::contents(base64_encode('R'))],
		]);

		$answer = $reader->files(
			read: GitHubRepoRead::of(repo: 'acme/pack'),
			selection: new GitHubFileSelection(paths: [' /README.md ', 'schemas/', ''], budget: new GitHubFileBudget(maxBytes: 1024, maxFiles: 10))
		);

		$this->assertSame(['files' => ['README.md' => 'R', 'schemas/zaak.json' => 'Z'], 'truncated' => false, 'source' => 'tree'], $answer);
		$this->assertSame(
			[$base . 'tarball/HEAD', $base . 'git/trees/HEAD?recursive=1', $base . 'contents/README.md', $base . 'contents/schemas/zaak.json'],
			$this->asked
		);
	}//end testFilesMatchExactPathsAndSlashPrefixesOnly()

	/**
	 * A complete file-by-file read logs no warning; a truncated one logs exactly one.
	 *
	 * @return void
	 */
	public function testOnlyATruncatedReadWarns(): void {
		$tree = (string)json_encode(['tree' => [['type' => 'blob', 'path' => 'a.md'], ['type' => 'blob', 'path' => 'b.md']]]);
		$base = 'https://api.github.com/repos/acme/pack/';
		$answers = [
			$base . 'git/trees/HEAD?recursive=1' => [200, $tree],
			$base . 'contents/a.md'              => [200, self::contents(base64_encode('A'))],
			$base . 'contents/b.md'              => [200, self::contents(base64_encode('B'))],
		];

		$quiet = $this->createMock(LoggerInterface::class);
		$quiet->expects($this->never())->method('warning');
		$this->reader($answers, $quiet)->files(
			read: GitHubRepoRead::of(repo: 'acme/pack'),
			selection: new GitHubFileSelection(paths: [], budget: new GitHubFileBudget(maxBytes: 1024, maxFiles: 10))
		);

		$loud = $this->createMock(LoggerInterface::class);
		$loud->expects($this->once())->method('warning')->with(
			$this->stringContains('stopped at its bound'),
			$this->callback(static fn (array $context): bool => $context['repo'] === 'acme/pack')
		);
		$this->reader($answers, $loud)->files(
			read: GitHubRepoRead::of(repo: 'acme/pack'),
			selection: new GitHubFileSelection(paths: [], budget: new GitHubFileBudget(maxBytes: 1, maxFiles: 10))
		);
	}//end testOnlyATruncatedReadWarns()
}//end class
