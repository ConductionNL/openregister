<?php

/**
 * The search dictionary's two concept schemes are seeded empty, and never touch what an administrator wrote.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Vocabulary;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\VocabularyImporterInterface;
use OCA\OpenRegister\Repair\RegisterDescriptorImport;
use OCA\OpenRegister\Repair\SeedVocabularyRegister;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Service\Search\SearchDictionaryProvider;
use OCA\OpenRegister\Service\VocabularyImportService;
use OCA\OpenRegister\Service\VocabularyObjectStore;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Create when missing, leave alone when present, never through the deprecating import.
 */
#[CoversClass(\OCA\OpenRegister\Service\VocabularyObjectStore::class)]
#[CoversClass(\OCA\OpenRegister\Service\VocabularyImportService::class)]
#[CoversClass(\OCA\OpenRegister\Repair\SeedVocabularyRegister::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Repair\RegisterDescriptorImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\VocabularyCsvReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\SkosNodeReader::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Repair\AppRegisterDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Repair\DescriptorVersion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\AppImport::class)]
final class SearchDictionarySchemeSeedTest extends TestCase {

	/**
	 * The schemes the object service holds, by uri.
	 *
	 * @var array<string, ObjectEntity>
	 */
	private array $stored = [];

	/**
	 * Every object saved, as [schema, data, uuid].
	 *
	 * @var array<int, array>
	 */
	private array $saved = [];

	private function objects(): ObjectOperationsInterface {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				$uri = ($config['filters']['uri'] ?? null);
				if ($uri === null) {
					throw new \LogicException('only a uri lookup is expected: no concept page, no deprecation sweep');
				}

				return isset($this->stored[$uri]) === true ? [$this->stored[$uri]] : [];
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$this->saved[] = [$options->target->schema, $object, $options->uuid];
				$entity = new ObjectEntity();
				$entity->setUuid('new-'.count($this->saved));
				return $entity;
			}
		);

		return $objects;
	}

	private function existing(string $uri, string $uuid): void {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject(['uri' => $uri, 'title' => 'Renamed by an administrator']);
		$this->stored[$uri] = $entity;
	}

	public function testTheStoreCreatesOnlyWhenTheUriIsUnknown(): void {
		$store = new VocabularyObjectStore($this->objects(), 'conceptScheme');
		$this->existing('u:present', 'p-1');

		$this->assertSame(['status' => 'created', 'uuid' => 'new-1'], $store->createIfMissing(['uri' => 'u:new', 'title' => 'T']));
		$this->assertSame(['status' => 'present', 'uuid' => 'p-1'], $store->createIfMissing(['uri' => 'u:present', 'title' => 'Other']));
		$this->assertSame([['conceptScheme', ['uri' => 'u:new', 'title' => 'T'], null]], $this->saved, 'the present scheme is not saved again');
	}

	public function testEnsureSchemeCreatesAnEmptySchemeAndNeverSweepsConcepts(): void {
		$importer = new VocabularyImportService(objectService: $this->objects(), logger: $this->createMock(LoggerInterface::class));

		$created = $importer->ensureScheme(['uri' => 'u:syn', 'title' => 'Search synonyms', 'description' => 'Groups.']);
		$this->existing('u:stop', 's-1');
		$present = $importer->ensureScheme(['uri' => 'u:stop', 'title' => 'Search stopwords']);

		$this->assertSame(['scheme' => 'u:syn', 'status' => 'created'], $created);
		$this->assertSame(['scheme' => 'u:stop', 'status' => 'present'], $present);
		$this->assertSame(
			[['conceptScheme', ['uri' => 'u:syn', 'title' => 'Search synonyms', 'publisher' => 'OpenRegister', 'version' => '1.0', 'source' => 'u:syn', 'description' => 'Groups.'], null]],
			$this->saved
		);
	}

	public function testTheRepairStepSeedsBothSchemesAndContinuesPastAFailure(): void {
		$importer = $this->createMock(VocabularyImporterInterface::class);
		$asked = [];
		$system = [];
		$importer->method('ensureScheme')->willReturnCallback(
			static function (array $scheme) use (&$asked, &$system): array {
				$asked[] = $scheme['uri'];
				$system[] = (new SystemOperationContext())->isActive();
				if ($scheme['uri'] === SearchDictionaryProvider::SYNONYM_SCHEME) {
					throw new RuntimeException('register not imported yet');
				}

				return ['scheme' => $scheme['uri'], 'status' => 'created'];
			}
		);
		$importer->expects($this->exactly(2))->method('importJsonLd')->willReturn(['scheme' => 'tooi', 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'deprecated' => 0]);
		$output = $this->createMock(IOutput::class);
		$warnings = [];
		$infos = [];
		$output->method('warning')->willReturnCallback(static function (string $m) use (&$warnings): void { $warnings[] = $m; });
		$output->method('info')->willReturnCallback(static function (string $m) use (&$infos): void { $infos[] = $m; });
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppPath')->willReturn((string)realpath(__DIR__.'/../../../..'));

		(new SeedVocabularyRegister(
			descriptors: new RegisterDescriptorImport(configurationService: $this->createMock(ConfigurationService::class), appManager: $apps, logger: $this->createMock(LoggerInterface::class)),
			importService: $importer
		))->run($output);

		$this->assertSame([SearchDictionaryProvider::SYNONYM_SCHEME, SearchDictionaryProvider::STOPWORD_SCHEME], $asked);
		$this->assertSame([true, true], $system, 'each scheme is ensured inside the trusted system scope');
		$this->assertFalse((new SystemOperationContext())->isActive(), 'the scope is closed again after the step');
		$this->assertContains('Search dictionary scheme skipped ('.SearchDictionaryProvider::SYNONYM_SCHEME.'): register not imported yet', $warnings);
		$this->assertContains('Created empty search dictionary scheme '.SearchDictionaryProvider::STOPWORD_SCHEME, $infos);
	}
}
