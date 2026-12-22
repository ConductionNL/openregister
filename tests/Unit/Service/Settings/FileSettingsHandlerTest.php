<?php

declare(strict_types=1);

/**
 * FileSettingsHandler Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 * @author   OpenRegister Team
 * @license  EUPL-1.2
 * @link     https://github.com/OpenRegister/OpenRegister
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Kernel\Contracts\Processes\ReviewPolicySettingsInterface;
use OCA\OpenRegister\Service\Decision\ReviewPolicyResolver;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Unit tests for FileSettingsHandler
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Comprehensive coverage requires many test methods
 */
class FileSettingsHandlerTest extends TestCase {
	/** @var FileSettingsHandler */
	private FileSettingsHandler $handler;

	/** @var IAppConfig&MockObject */
	private IAppConfig $appConfig;

	/**
	 * Set up test fixtures
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->handler = new FileSettingsHandler($this->appConfig, rules: new FileSettingRules());
	}

	/**
	 * Test getFileSettingsOnly returns default config when empty.
	 *
	 * @return void
	 */
	public function testGetFileSettingsReturnsDefaultWhenEmpty(): void {
		// The read also asks whether an OpenAnonymiser password is stored.
		$this->appConfig->method('getValueString')
			->willReturnMap(
				[
					['openregister', 'fileManagement', '', false, ''],
					['openregister', 'openAnonymiserPassword', '', false, ''],
				]
			);

		$result = $this->handler->getFileSettingsOnly();

		$this->assertFalse($result['vectorizationEnabled']);
		$this->assertNull($result['provider']);
		$this->assertSame('RECURSIVE_CHARACTER', $result['chunkingStrategy']);
		$this->assertSame(1000, $result['chunkSize']);
		$this->assertSame(200, $result['chunkOverlap']);
		$this->assertContains('txt', $result['enabledFileTypes']);
		$this->assertContains('pdf', $result['enabledFileTypes']);
		$this->assertContains('docx', $result['enabledFileTypes']);
		$this->assertContains('xlsx', $result['enabledFileTypes']);
		$this->assertCount(11, $result['enabledFileTypes']);
		$this->assertFalse($result['ocrEnabled']);
		$this->assertSame(['maxBytes' => 104857600], $result['textExtraction']);
		$this->assertArrayNotHasKey('maxFileSizeMB', $result);
		$this->assertSame('objects', $result['extractionScope']);
		$this->assertSame('llphant', $result['textExtractor']);
		$this->assertSame('background', $result['extractionMode']);
		$this->assertArrayNotHasKey('maxFileSize', $result);
		$this->assertSame(10, $result['batchSize']);
		$this->assertSame('', $result['dolphinApiEndpoint']);
		$this->assertSame('', $result['dolphinApiKey']);
		$this->assertSame('', $result['presidioApiEndpoint']);
		$this->assertSame('', $result['openAnonymiserApiEndpoint']);
		$this->assertFalse($result['entityRecognitionEnabled']);
		$this->assertSame('auto', $result['entityRecognitionMethod']);
		$this->assertSame('', $result['openAnonymiserUsername']);
		$this->assertFalse($result['openAnonymiserPasswordSet']);
		$this->assertArrayNotHasKey('openAnonymiserPassword', $result);
	}

	/**
	 * Test getFileSettingsOnly returns decoded config.
	 *
	 * @return void
	 */
	public function testGetFileSettingsReturnsDecodedConfig(): void {
		$config = [
			'vectorizationEnabled' => true,
			'provider' => 'openai',
			'chunkingStrategy' => 'FIXED_SIZE',
			'chunkSize' => 500,
			'chunkOverlap' => 100,
			'enabledFileTypes' => ['txt', 'pdf'],
			'ocrEnabled' => true,
			'maxFileSizeMB' => 50,
		];

		$this->appConfig->method('getValueString')
			->willReturn(json_encode($config));

		$result = $this->handler->getFileSettingsOnly();

		$this->assertTrue($result['vectorizationEnabled']);
		$this->assertSame('openai', $result['provider']);
		$this->assertSame('FIXED_SIZE', $result['chunkingStrategy']);
		$this->assertSame(500, $result['chunkSize']);
		$this->assertSame(100, $result['chunkOverlap']);
		$this->assertCount(2, $result['enabledFileTypes']);
		$this->assertTrue($result['ocrEnabled']);
		$this->assertSame(['maxBytes' => 52428800], $result['textExtraction']);
		$this->assertArrayNotHasKey('maxFileSizeMB', $result);
	}

	/**
	 * Test getFileSettingsOnly throws RuntimeException on error.
	 *
	 * @return void
	 */
	public function testGetFileSettingsThrowsRuntimeExceptionOnError(): void {
		$this->appConfig->method('getValueString')
			->willThrowException(new \Exception('Database error'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to retrieve File Management settings: Database error');

		$this->handler->getFileSettingsOnly();
	}

	/**
	 * Test updateFileSettingsOnly with full data.
	 *
	 * @return void
	 */
	public function testUpdateFileSettingsWithFullData(): void {
		$this->appConfig->expects($this->once())
			->method('setValueString')
			->with('openregister', 'fileManagement', $this->isType('string'));

		$data = [
			'vectorizationEnabled' => true,
			'provider' => 'openai',
			'chunkingStrategy' => 'FIXED_SIZE',
			'chunkSize' => 500,
			'chunkOverlap' => 50,
			'enabledFileTypes' => ['txt', 'pdf'],
			'ocrEnabled' => true,
			'textExtraction' => ['maxBytes' => 52428800],
			'extractionScope' => 'all',
			'textExtractor' => 'dolphin',
			'extractionMode' => 'immediate',
			'batchSize' => 20,
			'dolphinApiEndpoint' => 'http://dolphin:8080',
			'dolphinApiKey' => 'dk-123',
			'presidioApiEndpoint' => 'http://presidio:5001',
			'openAnonymiserApiEndpoint' => 'http://anon:5002',
			'entityRecognitionEnabled' => true,
			'entityRecognitionMethod' => 'presidio',
		];

		$result = $this->handler->updateFileSettingsOnly($data);

		$this->assertTrue($result['vectorizationEnabled']);
		$this->assertSame('openai', $result['provider']);
		$this->assertSame('FIXED_SIZE', $result['chunkingStrategy']);
		$this->assertSame(500, $result['chunkSize']);
		$this->assertSame(50, $result['chunkOverlap']);
		$this->assertCount(2, $result['enabledFileTypes']);
		$this->assertTrue($result['ocrEnabled']);
		$this->assertSame(['maxBytes' => 52428800], $result['textExtraction']);
		$this->assertSame('all', $result['extractionScope']);
		$this->assertSame('dolphin', $result['textExtractor']);
		$this->assertSame('immediate', $result['extractionMode']);
		$this->assertSame(20, $result['batchSize']);
		$this->assertSame('http://dolphin:8080', $result['dolphinApiEndpoint']);
		$this->assertSame('dk-123', $result['dolphinApiKey']);
		$this->assertSame('http://presidio:5001', $result['presidioApiEndpoint']);
		$this->assertSame('http://anon:5002', $result['openAnonymiserApiEndpoint']);
		$this->assertTrue($result['entityRecognitionEnabled']);
		$this->assertSame('presidio', $result['entityRecognitionMethod']);
	}

	/**
	 * Test updateFileSettingsOnly with empty data uses defaults.
	 *
	 * @return void
	 */
	public function testUpdateFileSettingsWithEmptyDataUsesDefaults(): void {
		$this->appConfig->expects($this->once())
			->method('setValueString');

		$result = $this->handler->updateFileSettingsOnly([]);

		$this->assertFalse($result['vectorizationEnabled']);
		$this->assertNull($result['provider']);
		$this->assertSame('RECURSIVE_CHARACTER', $result['chunkingStrategy']);
		$this->assertSame(1000, $result['chunkSize']);
		$this->assertSame(200, $result['chunkOverlap']);
		$this->assertCount(11, $result['enabledFileTypes']);
		$this->assertFalse($result['ocrEnabled']);
		$this->assertSame(['maxBytes' => 104857600], $result['textExtraction']);
		$this->assertArrayNotHasKey('maxFileSizeMB', $result);
		$this->assertSame('objects', $result['extractionScope']);
		$this->assertSame('llphant', $result['textExtractor']);
		$this->assertSame('background', $result['extractionMode']);
		$this->assertArrayNotHasKey('maxFileSize', $result);
		$this->assertSame(10, $result['batchSize']);
		$this->assertSame('', $result['dolphinApiEndpoint']);
		$this->assertSame('', $result['dolphinApiKey']);
		$this->assertSame('', $result['presidioApiEndpoint']);
		$this->assertSame('', $result['openAnonymiserApiEndpoint']);
		$this->assertFalse($result['entityRecognitionEnabled']);
		$this->assertSame('auto', $result['entityRecognitionMethod']);
	}

	/**
	 * Test updateFileSettingsOnly with partial data.
	 *
	 * @return void
	 */
	public function testUpdateFileSettingsWithPartialData(): void {
		$this->appConfig->expects($this->once())
			->method('setValueString');

		$result = $this->handler->updateFileSettingsOnly([
			'vectorizationEnabled' => true,
			'chunkSize' => 2000,
		]);

		$this->assertTrue($result['vectorizationEnabled']);
		$this->assertSame(2000, $result['chunkSize']);
		// Rest should be defaults.
		$this->assertNull($result['provider']);
		$this->assertSame('RECURSIVE_CHARACTER', $result['chunkingStrategy']);
		$this->assertSame(200, $result['chunkOverlap']);
	}

	/**
	 * `batchSize` is bounded on write. A zero or negative value made the cron
	 * job extract nothing and then log "no pending files" for a queue that was
	 * not empty; an unbounded one let a single tick attempt
	 * MAX_PENDING_WINDOWS x batchSize files.
	 *
	 *
	 * @param mixed $given    The value as supplied by the caller.
	 * @param int   $expected The value that must be stored.
	 */
	#[DataProvider('provideBatchSizes')]
	public function testBatchSizeIsBoundedOnWrite(mixed $given, int $expected): void {
		$result = $this->handler->updateFileSettingsOnly(['batchSize' => $given]);

		$this->assertSame($expected, $result['batchSize']);
	}

	/**
	 * The same bound applies on read. Installations that stored a batch size
	 * before the write-side clamp existed still have that value in appconfig, and
	 * the cron job hands it straight to extractPendingFiles() with nothing in
	 * between — so a bound that only guards the write path leaves them exposed.
	 *
	 *
	 * @param mixed $given    The value already stored in appconfig.
	 * @param int   $expected The value that must come back out.
	 */
	#[DataProvider('provideBatchSizes')]
	public function testBatchSizeIsBoundedOnRead(mixed $given, int $expected): void {
		$this->appConfig->method('getValueString')
			->willReturn(json_encode(['batchSize' => $given]));

		$result = $this->handler->getFileSettingsOnly();

		$this->assertSame($expected, $result['batchSize']);
	}

	/**
	 * A stored config without a batch size must not gain one on read: the cron
	 * job has its own DEFAULT_BATCH_SIZE fallback for exactly that case.
	 *
	 * @return void
	 */
	public function testReadDoesNotInventABatchSize(): void {
		$this->appConfig->method('getValueString')
			->willReturn(json_encode(['extractionMode' => 'cron']));

		$result = $this->handler->getFileSettingsOnly();

		$this->assertArrayNotHasKey('batchSize', $result);
	}

	/**
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public static function provideBatchSizes(): array {
		return [
			'zero becomes one'        => [0, 1],
			'negative becomes one'    => [-5, 1],
			'above the cap is capped' => [5000, 500],
			'a sane value is kept'    => [25, 25],
			'the cap itself is kept'  => [500, 500],
		];
	}

	/**
	 * Test updateFileSettingsOnly throws RuntimeException on error.
	 *
	 * @return void
	 */
	public function testUpdateFileSettingsThrowsRuntimeExceptionOnError(): void {
		$this->appConfig->method('setValueString')
			->willThrowException(new \Exception('Write error'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to update File Management settings: Write error');

		$this->handler->updateFileSettingsOnly(['vectorizationEnabled' => true]);
	}

	/**
	 * Test updateFileSettingsOnly stores correct JSON.
	 *
	 * @return void
	 */
	public function testUpdateFileSettingsStoresCorrectJson(): void {
		$storedJson = null;
		$this->appConfig->expects($this->once())
			->method('setValueString')
			->willReturnCallback(function ($app, $key, $value) use (&$storedJson) {
				$storedJson = $value;
				return true;
			});

		$this->handler->updateFileSettingsOnly(['vectorizationEnabled' => true, 'chunkSize' => 777]);

		$decoded = json_decode($storedJson, true);
		$this->assertTrue($decoded['vectorizationEnabled']);
		$this->assertSame(777, $decoded['chunkSize']);
		$this->assertArrayHasKey('enabledFileTypes', $decoded);
	}

	/**
	 * A handler built without the container cannot check a review default:
	 * the save is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testAReviewDefaultWithoutTheReviewPolicyIsRefused(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('A review default cannot be checked without the review policy.');
		$this->handler->updateFileSettingsOnly(['anonymisationReview' => ['ownership' => 'decider']]);
	}

	/**
	 * The instance review default is kept, normalised, and an unsound one is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-a-reviewers-decision-is-changed-only-by-that-reviewer-or-a-supervisor-req-rod-001
	 */
	public function testTheReviewDefaultIsKeptAndChecked(): void {
		$stored = '';
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored): bool {
				if ($key === 'fileManagement') {
					$stored = $value;
				}

				return true;
			}
		);
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$stored): string {
				return ($key === 'fileManagement' ? $stored : $default);
			}
		);

		// The handler checks a review default through the Processes port, looked up when a default is saved.
		// normalise() reads none of the resolver's collaborators, so the real resolver is built without them.
		$reviewPolicy = (new ReflectionClass(ReviewPolicyResolver::class))->newInstanceWithoutConstructor();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ReviewPolicySettingsInterface::class)->willReturn($reviewPolicy);
		$this->handler = new FileSettingsHandler(appConfig: $this->appConfig, rules: new FileSettingRules(), container: $container);

		$kept = ['ownership' => 'decider', 'supervisors' => ['woo-coordinator'], 'hideOthers' => false];
		$result = $this->handler->updateFileSettingsOnly(['anonymisationReview' => ['ownership' => 'decider', 'supervisors' => ['woo-coordinator']]]);
		$this->assertSame($kept, $result['anonymisationReview']);

		// The admin form never sends the key: a save without it keeps the stored default.
		$this->assertSame($kept, $this->handler->updateFileSettingsOnly(['chunkSize' => 500])['anonymisationReview']);
		$this->assertSame($kept, $this->handler->getFileSettingsOnly()['anonymisationReview']);

		// An explicit null clears it.
		$this->assertNull($this->handler->updateFileSettingsOnly(['anonymisationReview' => null])['anonymisationReview']);
		$this->assertNull($this->handler->getFileSettingsOnly()['anonymisationReview']);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('decidr');
		$this->handler->updateFileSettingsOnly(['anonymisationReview' => ['ownership' => 'decidr']]);
	}

	/**
	 * A save that names only some keys keeps the stored value of every other
	 * key. A save of the anonymisation block alone used to put entity
	 * recognition back to off, so every later anonymise call answered
	 * detection_disabled.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-per-domain-settings-must-follow-a-sliced-typed-getupdate-pattern-persisted-as-json-in-iappconfig
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-management/spec.md#scenario-update-applies-patch-merge-over-stored-values
	 */
	public function testAPartialSaveKeepsTheStoredValueOfEveryOtherKey(): void {
		$stored = '';
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored): bool {
				if ($key === 'fileManagement') {
					$stored = $value;
				}

				return true;
			}
		);
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$stored): string {
				if ($key === 'fileManagement') {
					return $stored;
				}

				return $default;
			}
		);

		$this->handler->updateFileSettingsOnly(['entityRecognitionEnabled' => true, 'entityRecognitionMethod' => 'regex', 'chunkSize' => 500]);

		$result = $this->handler->updateFileSettingsOnly(['anonymisation' => ['confidenceThreshold' => 0.6]]);
		$this->assertTrue($result['entityRecognitionEnabled']);
		$this->assertSame('regex', $result['entityRecognitionMethod']);
		$this->assertSame(500, $result['chunkSize']);
		$this->assertSame(0.6, $result['anonymisation']['confidenceThreshold']);

		$read = $this->handler->getFileSettingsOnly();
		$this->assertTrue($read['entityRecognitionEnabled']);
		$this->assertSame('regex', $read['entityRecognitionMethod']);

		// A key the save names is taken as sent; null still means the default.
		$this->assertFalse($this->handler->updateFileSettingsOnly(['entityRecognitionEnabled' => false])['entityRecognitionEnabled']);
		$this->assertSame('auto', $this->handler->updateFileSettingsOnly(['entityRecognitionMethod' => null])['entityRecognitionMethod']);
		$this->assertSame(500, $this->handler->getFileSettingsOnly()['chunkSize']);
	}
}
