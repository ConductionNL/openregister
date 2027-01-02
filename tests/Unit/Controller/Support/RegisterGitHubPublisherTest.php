<?php

/**
 * RegisterGitHubPublisher: publishing a register's OAS to GitHub.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\LazyObjectTransfer;
use OCA\OpenRegister\Controller\Support\ObjectTransfer;
use OCA\OpenRegister\Controller\Support\RegisterExchange;
use OCA\OpenRegister\Controller\Support\RegisterIntegrations;
use OCA\OpenRegister\Controller\Support\RegisterMappers;
use OCA\OpenRegister\Controller\Support\RegisterServices;
use OCA\OpenRegister\Controller\Support\RegisterGitHubPublisher;
use OCA\OpenRegister\Controller\Support\RegistersControllerServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileWrite;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Kernel\Contracts\GitHubClientInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterBundlesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\MigrationPackDefinitionsInterface;
use OCA\OpenRegister\Service\OasService;
use OCA\OpenRegister\Service\RegisterService;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandler;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The OAS lands at the asked path and branch; the answer says whether that branch is the one GitHub indexes.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\RegisterGitHubPublisher::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterIntegrations::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterExchange::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegistersControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Serializer\RegisterSerializer::class)]
class RegisterGitHubPublisherTest extends TestCase {
	/**
	 * The GitHub client double.
	 *
	 * @var GitHubClientInterface&MockObject
	 */
	private GitHubClientInterface&MockObject $github;

	/**
	 * The OAS service double.
	 *
	 * @var OasService&MockObject
	 */
	private OasService&MockObject $oas;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->github = $this->createMock(GitHubClientInterface::class);
		$this->oas    = $this->createMock(OasService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function publisher(array $params): RegisterGitHubPublisher {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$schemas = $this->createMock(SchemaMapper::class);
		return new RegisterGitHubPublisher(
			$request,
			new RegistersControllerServices(
				session: new ControllerSession(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->logger,
				),
				mappers: new RegisterMappers(
					catalog: new SchemaCatalog(
						registers: $this->createMock(RegisterMapper::class),
						schemas: $schemas,
						tables: $this->createMock(MagicMapper::class),
					),
					auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				),
				registers: new RegisterServices(
					registerService: $this->createMock(RegisterService::class),
					registerCacheHandler: $this->createMock(RegisterCacheHandler::class),
					registerSerializer: new RegisterSerializer($schemas, $this->createMock(LoggerInterface::class)),
					migrationPacks: $this->createMock(MigrationPackDefinitionsInterface::class),
				),
				exchange: new RegisterExchange(
					integrations: new RegisterIntegrations(
						bundles: $this->createMock(RegisterBundlesInterface::class),
						githubService: $this->github,
						oasService: $this->oas,
						container: $this->createMock(ContainerInterface::class),
					),
					transfer: LazyObjectTransfer::holding(transfer: new ObjectTransfer(
						exportService: $this->createMock(ObjectExporterInterface::class),
						importService: $this->createMock(ObjectImporterInterface::class),
					)),
				),
			)
		);
	}

	private function register(): Register {
		$register = new Register();
		$register->setId(5);
		$register->setSlug('zaken');
		$register->setTitle('Zaken');
		return $register;
	}

	public function testOwnerAndRepoAreRequired(): void {
		$this->github->expects($this->never())->method('publishConfiguration');
		foreach ([['repo' => 'r'], ['owner' => 'o'], ['owner' => '', 'repo' => 'r']] as $params) {
			$response = $this->publisher($params)->publish($this->register());
			$this->assertSame(400, $response->getStatus());
			$this->assertSame(['error' => 'Owner and repo parameters are required'], $response->getData());
		}
	}

	public function testTheOasIsWrittenOverTheExistingFileOnTheDefaultBranch(): void {
		$this->oas->expects($this->once())->method('createOas')->with('5')->willReturn(['openapi' => '3.1.0', 'url' => 'a/b']);
		$this->github->method('getFileSha')->willReturn('sha-old');
		$this->github->method('getRepositoryInfo')->with('conduction', 'specs')->willReturn(['default_branch' => 'main']);
		$this->github->expects($this->once())->method('publishConfiguration')->with(
			$this->callback(
				static fn (GitHubFileLocation $location): bool => $location->owner === 'conduction' && $location->repo === 'specs'
					&& $location->path === 'oas/zaken.json' && $location->branch === 'main'
			),
			$this->callback(
				static fn (GitHubFileWrite $write): bool => $write->fileSha === 'sha-old' && $write->commitMessage === 'Update register OAS: Zaken'
					&& json_decode($write->content, true) === ['openapi' => '3.1.0', 'url' => 'a/b'] && str_contains($write->content, 'a/b')
			)
		)->willReturn(['commit_sha' => 'c1', 'commit_url' => 'https://gh/c1', 'file_url' => 'https://gh/f']);

		$response = $this->publisher(['owner' => 'conduction', 'repo' => 'specs', 'path' => '/oas/zaken.json'])->publish($this->register());
		$data     = $response->getData();
		$this->assertSame(200, $response->getStatus());
		$this->assertTrue($data['success']);
		$this->assertSame(5, $data['registerId']);
		$this->assertSame(['c1', 'https://gh/c1', 'https://gh/f'], [$data['commit_sha'], $data['commit_url'], $data['file_url']]);
		$this->assertSame('main', $data['branch']);
		$this->assertSame('main', $data['default_branch']);
		$this->assertStringStartsWith('Register OAS published successfully to GitHub. Note: GitHub Code Search', $data['message']);
		$this->assertSame('File published successfully. GitHub Code Search indexing may take a few minutes.', $data['indexing_note']);
	}

	public function testANewFileOnAnotherBranchGetsTheSlugPathAndANote(): void {
		$this->oas->method('createOas')->willReturn([]);
		$this->github->method('getFileSha')->willThrowException(new RuntimeException('404'));
		$this->github->method('getRepositoryInfo')->willReturn(['default_branch' => 'trunk']);
		$this->github->expects($this->once())->method('publishConfiguration')->with(
			$this->callback(static fn (GitHubFileLocation $location): bool => $location->path === 'zaken_openregister.json' && $location->branch === 'dev'),
			$this->callback(static fn (GitHubFileWrite $write): bool => $write->fileSha === null && $write->commitMessage === 'Eigen bericht')
		)->willReturn(['commit_sha' => 'c2', 'commit_url' => 'u', 'file_url' => 'f']);

		$data = $this->publisher(['owner' => 'o', 'repo' => 'r', 'branch' => 'dev', 'commitMessage' => 'Eigen bericht'])
			->publish($this->register())->getData();
		$this->assertStringContainsString("Published to branch 'dev' (default is 'trunk')", $data['message']);
		$this->assertSame("Published to non-default branch. For discovery, publish to 'trunk' branch.", $data['indexing_note']);
		$this->assertSame('trunk', $data['default_branch']);
	}

	public function testAnUnknownDefaultBranchIsLoggedAndNotNoted(): void {
		$this->oas->method('createOas')->willReturn([]);
		$this->github->method('getRepositoryInfo')->willThrowException(new RuntimeException('rate limited'));
		$this->github->method('publishConfiguration')->willReturn(['commit_sha' => 'c', 'commit_url' => 'u', 'file_url' => 'f']);
		$this->logger->expects($this->once())->method('warning');

		$data = $this->publisher(['owner' => 'o', 'repo' => 'r', 'branch' => 'dev'])->publish($this->register())->getData();
		$this->assertNull($data['default_branch']);
		$this->assertStringStartsWith('Register OAS published successfully to GitHub. Note: GitHub Code Search', $data['message']);
		$this->assertSame('File published successfully. GitHub Code Search indexing may take a few minutes.', $data['indexing_note']);
	}

	public function testAMissingRegisterAndAFailureAreLoggedAnswers(): void {
		$this->logger->expects($this->exactly(2))->method('error');
		$missing = $this->publisher([])->registerMissing(9);
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'Register not found'], $missing->getData());

		$failed = $this->publisher([])->failure(new RuntimeException('token expired'));
		$this->assertSame(500, $failed->getStatus());
		$this->assertSame(['error' => 'Failed to publish register OAS: token expired'], $failed->getData());
	}
}
