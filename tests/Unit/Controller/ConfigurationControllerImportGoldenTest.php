<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\ConfigurationControllerFactory;
use Exception;
use OCA\OpenRegister\Controller\ConfigurationController;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Kernel\Contracts\GitHubClientInterface;
use OCA\OpenRegister\Service\Configuration\GitLabHandler;
use OCA\OpenRegister\Service\Configuration\GitLabProjectRef;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Service\NotificationService;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;

/**
 * Golden test for the configuration import pipeline behind importFromGitHub(),
 * importFromGitLab() and importFromUrl().
 *
 * Every case records each collaborator call (the admin check with the acting
 * user, the GitHub and GitLab clients, the configuration mapper and service, the logger)
 * and the response, and compares the recording with
 * fixtures/configuration-import-golden.json. Only the session user `alice` is
 * an administrator; a caller-supplied userId never counts. Dates are replaced
 * by a marker. Set UPDATE_GOLDEN=1 to rewrite the fixture.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ConfigurationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConfigurationMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConfigurationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConfigurationPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConfigurationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConfigurationImport::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\GitLabProjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ConfigurationControllerImportGoldenTest extends TestCase {
	private const FIXTURE = __DIR__ . '/fixtures/configuration-import-golden.json';

	/** @var list<array<string, mixed>> */
	private array $calls = [];

	/** @var array<string, mixed>|null */
	private static ?array $recorded = null;

	/** @var array<string, mixed> */
	private static array $golden = [];

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function cases(): array {
		$github = ['owner' => 'acme', 'repo' => 'conf', 'path' => 'a/b.json', 'branch' => 'dev'];
		$gitlab = ['namespace' => 'acme', 'project' => 'conf', 'path' => 'c/d.json', 'ref' => 'release'];
		$full = [
			'info' => ['version' => '2.1.0', 'title' => 'Info title', 'description' => 'Info description'],
			'x-openregister' => ['app' => 'myapp', 'type' => 'app', 'version' => '9', 'title' => 'X', 'description' => 'Y'],
			'components' => ['registers' => [['slug' => 'ignored']]],
		];
		return [
			'no session' => [['user' => null, 'params' => $github]],
			'non-admin session' => [['user' => 'bob', 'params' => $github]],
			'non-admin session with a forged userId' => [['user' => 'bob', 'params' => $github + ['userId' => 'alice', 'requestedBy' => 'alice']]],
			'missing github parameters' => [['user' => 'alice', 'params' => ['owner' => 'acme']]],
			'github client throws without a code' => [['user' => 'alice', 'params' => $github, 'fetchThrows' => ['boom', 0]]],
			'github client throws a 404' => [['user' => 'alice', 'params' => $github, 'fetchThrows' => ['not found', 404]]],
			'github client throws a 302' => [['user' => 'alice', 'params' => $github, 'fetchThrows' => ['moved', 302]]],
			'github client throws a 400' => [['user' => 'alice', 'params' => $github, 'fetchThrows' => ['bad', 400]]],
			'github client throws a 599' => [['user' => 'alice', 'params' => $github, 'fetchThrows' => ['edge', 599]]],
			'app id keeps underscores and dashes' => [['user' => 'alice', 'params' => $github, 'config' => [
				'components' => ['registers' => [['slug' => 'My_Reg-2 x']]],
			]]],
			'github client throws a 600' => [['user' => 'alice', 'params' => $github, 'fetchThrows' => ['odd', 600]]],
			'configuration exists' => [['user' => 'alice', 'params' => $github, 'config' => $full, 'existing' => 1]],
			'full metadata' => [['user' => 'alice', 'params' => $github + ['syncEnabled' => false, 'syncInterval' => '12'], 'config' => $full]],
			'sync enabled as a string' => [['user' => 'alice', 'params' => $github + ['syncEnabled' => 'true'], 'config' => $full]],
			'app id from the first register slug' => [['user' => 'alice', 'params' => ['owner' => 'acme', 'repo' => 'conf', 'path' => 'p.json'], 'config' => [
				'x-openregister' => ['version' => '3.0', 'title' => 'XT'],
				'components' => ['registers' => [['slug' => 'Woo Register!'], ['slug' => 'second']]],
			]]],
			'app id from the first register key' => [['user' => 'alice', 'params' => $github, 'config' => [
				'components' => ['registers' => ['dcat-reg' => ['title' => 'no slug']]],
			]]],
			'app id falls back when registers are a list without slugs' => [['user' => 'alice', 'params' => $github, 'config' => [
				'components' => ['registers' => ['not-an-array']],
			]]],
			'app id falls back without registers' => [['user' => 'alice', 'params' => $github, 'config' => ['info' => ['title' => 'Only title']]]],
			'import throws' => [['user' => 'alice', 'params' => $github, 'config' => $full, 'importThrows' => 'import failed']],
			'gitlab import, non-admin session' => [['user' => 'bob', 'params' => $gitlab, 'action' => 'importFromGitLab']],
			'gitlab import, non-admin session with a forged userId' => [['user' => 'bob', 'params' => $gitlab + ['userId' => 'alice'], 'action' => 'importFromGitLab']],
			'gitlab import, admin' => [['user' => 'alice', 'params' => $gitlab, 'action' => 'importFromGitLab', 'config' => $full]],
			'url import without a url' => [['user' => 'alice', 'params' => [], 'action' => 'importFromUrl']],
			'url import with an invalid url' => [['user' => 'alice', 'params' => ['url' => 'not a url'], 'action' => 'importFromUrl']],
		];
	}

	/**
	 * Each import-from-source request fetches the config, builds the Configuration entity and runs the standard import.
	 *
	 * @param array<string, mixed> $case The recorded case
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-import-a-configuration-from-a-remote-source
	 */
	#[DataProvider('cases')]
	public function testImportMatchesTheRecording(array $case): void {
		$this->calls = [];
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturnCallback(function () use ($case) {
			$this->calls[] = ['request.getParams' => []];
			return $case['params'];
		});

		$userSession = $this->createMock(IUserSession::class);
		$user = null;
		if ($case['user'] !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($case['user']);
		}

		$userSession->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(function (string $uid) {
			$this->calls[] = ['groupManager.isAdmin' => $uid];
			return $uid === 'alice';
		});

		$controller = ConfigurationControllerFactory::create(
			'openregister',
			$request,
			$this->mapper($case),
			$this->service($case),
			$this->createMock(NotificationService::class),
			$this->github($case),
			$this->gitlab($case),
			$this->createMock(IAppManager::class),
			$this->logger(),
			$userSession,
			$groupManager
		);

		$action = $case['action'] ?? 'importFromGitHub';
		$response = $controller->$action();
		$actual = ['calls' => $this->calls, 'status' => $response->getStatus(), 'data' => $response->getData()];
		$this->compare($this->name() . ' ' . $this->dataName(), $actual);
	}

	/**
	 * @param array<string, mixed> $case
	 */
	private function github(array $case): GitHubClientInterface {
		$github = $this->createMock(GitHubClientInterface::class);
		$github->method('getFileContent')->willReturnCallback(function (GitHubFileLocation $file) use ($case) {
			$this->calls[] = ['github.getFileContent' => [$file->owner, $file->repo, $file->path, $file->branch]];
			if (isset($case['fetchThrows']) === true) {
				throw new Exception($case['fetchThrows'][0], $case['fetchThrows'][1]);
			}

			return $case['config'] ?? [];
		});
		return $github;
	}

	/**
	 * @param array<string, mixed> $case
	 */
	private function gitlab(array $case): GitLabHandler {
		$gitlab = $this->createMock(GitLabHandler::class);
		$gitlab->method('getProjectByPath')->willReturnCallback(function (...$args) {
			$this->calls[] = ['gitlab.getProjectByPath' => $args];
			return ['id' => 77];
		});
		$gitlab->method('fileContent')->willReturnCallback(function (GitLabProjectRef $project, string $path) use ($case) {
			$this->calls[] = ['gitlab.getFileContent' => [$project->projectId, $path, $project->ref]];
			return $case['config'] ?? [];
		});
		$gitlab->method('getApiBase')->willReturnCallback(function () {
			$this->calls[] = ['gitlab.getApiBase' => []];
			return 'https://gitlab.example/api/v4';
		});
		return $gitlab;
	}

	/**
	 * @param array<string, mixed> $case
	 */
	private function mapper(array $case): ConfigurationMapper {
		$mapper = $this->createMock(ConfigurationMapper::class);
		$mapper->method('findByApp')->willReturnCallback(function (...$args) use ($case) {
			$this->calls[] = ['mapper.findByApp' => $args];
			if (isset($case['existing']) === false) {
				return [];
			}

			$existing = new Configuration();
			$existing->setId($case['existing']);
			return [$existing];
		});
		$mapper->method('insert')->willReturnCallback(function (Configuration $configuration) {
			$this->calls[] = ['mapper.insert' => $this->snapshot($configuration)];
			$configuration->setId(42);
			return $configuration;
		});
		$mapper->method('update')->willReturnCallback(function (Configuration $configuration) {
			$this->calls[] = ['mapper.update' => $this->snapshot($configuration)];
			return $configuration;
		});
		return $mapper;
	}

	/**
	 * @param array<string, mixed> $case
	 */
	private function service(array $case): ConfigurationService {
		$service = $this->createMock(ConfigurationService::class);
		$service->method('importFromJson')->willReturnCallback(function (...$args) use ($case) {
			$args[1] = $this->snapshot($args[1]);
			$this->calls[] = ['service.importFromJson' => $args];
			if (isset($case['importThrows']) === true) {
				throw new Exception($case['importThrows']);
			}

			return ['registers' => [1, 2], 'schemas' => [3], 'objects' => []];
		});
		return $service;
	}

	private function logger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(function (...$args) use ($level) {
				unset($args[1]['line'], $args[1]['file']);
				$this->calls[] = ['logger.' . $level => $args];
			});
		}

		return $logger;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function snapshot(Configuration $configuration): array {
		$fields = $configuration->jsonSerialize();
		foreach (['lastChecked', 'lastSyncDate', 'created', 'updated'] as $date) {
			if ($fields[$date] !== null) {
				$fields[$date] = '(date)';
			}
		}

		$fields['(updated fields)'] = array_keys($configuration->getUpdatedFields());
		sort($fields['(updated fields)']);
		return $fields;
	}

	/**
	 * @param array<string, mixed> $actual
	 */
	private function compare(string $key, array $actual): void {
		$actual = json_decode((string)json_encode($actual), true);
		if (getenv('UPDATE_GOLDEN') === '1') {
			if (self::$recorded === null) {
				self::$recorded = [];
			}

			self::$recorded[$key] = $actual;
			ksort(self::$recorded);
			file_put_contents(
				self::FIXTURE,
				json_encode(self::$recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
			);
			self::$golden = self::$recorded;
		}

		if (self::$golden === []) {
			self::$golden = json_decode((string)file_get_contents(self::FIXTURE), true);
		}

		$this->assertArrayHasKey($key, self::$golden);
		$this->assertSame(self::$golden[$key], $actual);
	}
}
