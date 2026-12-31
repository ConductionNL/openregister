<?php

/**
 * Unit tests for the `text` match rule of x-openregister-dedup.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Quality
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-can-declare-text-similarity-as-a-match-rule-req-ndt-003
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use DateTime;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\TextSignature as TextSignatureRow;
use OCA\OpenRegister\Db\TextSignatureMapper;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Service\File\FileReadScope;
use OCA\OpenRegister\Files\Service\File\FileScopeReader;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Controller\DuplicateController;
use OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices;
use OCA\OpenRegister\Search\Service\Quality\DedupScoringSources;
use OCA\OpenRegister\Search\Service\Quality\DismissedPairStore;
use OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionService;
use OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity;
use OCA\OpenRegister\Search\Service\Quality\SimilarityCalculator;
use OCA\OpenRegister\Search\Service\Quality\TextGroupFinder;
use OCA\OpenRegister\Service\Quality\DedupAnnotationValidator;
use OCA\OpenRegister\Service\Quality\TextSignature;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Two objects compared by the text of their attached files, through DuplicateController::index() (REQ-NDT-003).
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionService::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\PayloadComparator::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\DedupRuleResolver::class)]
#[CoversClass(\OCA\OpenRegister\Service\Quality\DedupAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\FileScopeReader::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\DuplicateController::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\DuplicateDetection::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\DedupRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\DedupScoringSources::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\SimilarityCalculator::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\ComparedValues::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\TextGroupFinder::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\TextGroups::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\TextSignature::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\TextSignature::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\DedupConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\DedupRunSources::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\DedupTextSources::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Controller\Support\DuplicatePairDismissals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Controller\Support\NearDuplicateSearch::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Quality\DismissedPairFilter::class)]
final class DuplicateTextRuleTest extends TestCase {

	/**
	 * The stored signature rows, keyed by file id.
	 *
	 * @var array<int, TextSignatureRow>
	 */
	private array $rows = [];

	/**
	 * The files attached to each object.
	 *
	 * @var array<string, list<int>>
	 */
	private array $objectFiles = [];

	/**
	 * Whether reading the stored signatures fails.
	 *
	 * @var boolean
	 */
	private bool $signaturesFail = false;

	/**
	 * The warnings the service logged.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * Store the signature row of a text for a file.
	 *
	 * @param int    $fileId The file id.
	 * @param string $text   The text.
	 *
	 * @return void
	 */
	private function store(int $fileId, string $text): void {
		$this->rows[$fileId] = TextSignatureRow::fromRecord($fileId, (new TextSignature())->sign($text), new DateTime('2026-11-13 10:00:00'));
	}//end store()

	/**
	 * An object with this uuid and payload.
	 *
	 * @param string               $uuid    The uuid.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(string $uuid, array $payload): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($payload);

		return $object;
	}//end object()

	/**
	 * The duplicates review of a schema whose annotation holds these rules, over these objects.
	 *
	 * @param list<array<string, mixed>> $rules   The schema's match rules.
	 * @param list<ObjectEntity>         $objects The stored objects.
	 *
	 * @return array<string, mixed> The response data of DuplicateController::index().
	 */
	private function review(array $rules, array $objects): array {
		$objectService = $this->createMock(ObjectOperationsInterface::class);
		$objectService->method('findAll')->willReturn($objects);

		$register = new Register();
		$register->setId(1);
		$register->setSlug('woo');
		$register->setSchemas([1]);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-dedup' => ['matchRules' => $rules, 'threshold' => 0.9]]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findInIds')->willReturn($schema);

		$files = $this->createMock(FileMapperInterface::class);
		$files->method('getFileIdsForObjects')->willReturnCallback(
			fn (array $uuids): array => array_intersect_key($this->objectFiles, array_flip($uuids))
		);
		$signatures = $this->createMock(TextSignatureMapper::class);
		$signatures->method('findByFileIds')->willReturnCallback(
			function (array $fileIds): array {
				if ($this->signaturesFail === true) {
					throw new \RuntimeException('signature table unreadable');
				}

				return array_intersect_key($this->rows, array_flip($fileIds));
			}
		);
		$warnings = &$this->warnings;
		$logger = new class ($warnings) extends \Psr\Log\AbstractLogger {
			/**
			 * @param list<string> $warnings The warnings, by reference.
			 */
			public function __construct(private array &$warnings) {
			}

			public function log($level, \Stringable|string $message, array $context = []): void {
				if ($level === 'warning') {
					$this->warnings[] = (string) $message;
				}
			}
		};

		$dismissals = $this->createMock(DismissedPairStore::class);
		$dismissals->method('activeFor')->willReturn([]);

		$service = new DuplicateDetectionService(
			new \OCA\OpenRegister\Search\Service\Quality\DedupRunSources(objects: $objectService, schemaLookup: \OCA\OpenRegister\Service\RegisterScopedSchemaResolvers::over(registerMapper: $registers, schemaMapper: $schemas), dismissals: $dismissals),
			new DedupScoringSources(
				new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class)),
				new SimilarityCalculator()
			),
			new \OCA\OpenRegister\Search\Service\Quality\DedupTextSources(groups: $this->createMock(TextGroupFinder::class), objects: new ObjectTextSimilarity(new FileScopeReader($files, $this->createMock(FileReadScope::class)), $signatures)),
			$logger
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => $default);
		$controller = new DuplicateController(
			$request,
			new DuplicateControllerServices(
				new \OCA\OpenRegister\Search\Controller\Support\DuplicateDetection($service),
				$dismissals,
				$objectService,
				new ControllerSession($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), new NullLogger())
			)
		);

		return $controller->index(register: 'woo', schema: 'besluit')->getData();
	}//end review()

	/**
	 * Two objects whose attached files are near-identical are paired, matched on text.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#scenario-the-duplicates-review-shows-a-text-duplicate
	 *
	 * @return void
	 */
	public function testTwoObjectsWithNearIdenticalFilesArePaired(): void {
		$letter = NearDuplicateTexts::letter(seed: 7);
		$this->store(fileId: 1, text: $letter);
		$this->store(fileId: 2, text: NearDuplicateTexts::letter(seed: 8));
		$this->store(fileId: 3, text: NearDuplicateTexts::edited(text: $letter, positions: [3]));
		$this->store(fileId: 4, text: NearDuplicateTexts::letter(seed: 9));
		$this->objectFiles = ['a' => [1, 2], 'b' => [3], 'c' => [4]];

		$data = $this->review(
			rules: [['method' => 'text']],
			objects: [
				self::object(uuid: 'a', payload: ['title' => 'Besluit']),
				self::object(uuid: 'b', payload: ['title' => 'Doorgestuurd']),
				self::object(uuid: 'c', payload: ['title' => 'Anders']),
			]
		);

		$this->assertSame(1, $data['total']);
		$this->assertSame(['a', 'b'], [$data['items'][0]['objectA'], $data['items'][0]['objectB']]);
		$this->assertSame(['text'], $data['items'][0]['matchedOn']);
		$this->assertGreaterThanOrEqual(0.9, $data['items'][0]['score']);
	}//end testTwoObjectsWithNearIdenticalFilesArePaired()

	/**
	 * An object without files scores zero on the text rule, so equal titles alone no longer reach the cut-off.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutFilesScoresZero(): void {
		$this->store(fileId: 1, text: NearDuplicateTexts::letter(seed: 7));
		$this->objectFiles = ['a' => [1], 'b' => []];
		$objects           = [self::object(uuid: 'a', payload: ['title' => 'Besluit']), self::object(uuid: 'b', payload: ['title' => 'Besluit'])];

		$data = $this->review(rules: [['field' => 'title', 'method' => 'exact'], ['method' => 'text']], objects: $objects);
		$this->assertSame(0, $data['total']);

		$titleOnly = $this->review(rules: [['field' => 'title', 'method' => 'exact']], objects: $objects);
		$this->assertSame(1, $titleOnly['total']);
		$this->assertSame(['title'], $titleOnly['items'][0]['matchedOn']);
	}//end testAnObjectWithoutFilesScoresZero()

	/**
	 * Signatures that cannot be read are logged and score the text rule zero; the review still answers.
	 *
	 * @return void
	 */
	public function testUnreadableSignaturesAreLoggedAndScoreTheTextRuleZero(): void {
		$letter = NearDuplicateTexts::letter(seed: 7);
		$this->store(fileId: 1, text: $letter);
		$this->store(fileId: 3, text: NearDuplicateTexts::edited(text: $letter, positions: [3]));
		$this->objectFiles  = ['a' => [1], 'b' => [3]];
		$this->signaturesFail = true;

		$data = $this->review(
			rules: [['method' => 'text']],
			objects: [self::object(uuid: 'a', payload: ['title' => 'Besluit']), self::object(uuid: 'b', payload: ['title' => 'Besluit'])]
		);

		$this->assertSame(0, $data['total']);
		$this->assertSame(['Duplicate detection could not read the text signatures: signature table unreadable'], $this->warnings);
	}//end testUnreadableSignaturesAreLoggedAndScoreTheTextRuleZero()

	/**
	 * The annotation validator accepts a text rule without a field, and still refuses other rules without one.
	 *
	 * @return void
	 */
	public function testTheValidatorAcceptsATextRuleWithoutAField(): void {
		$validator = new DedupAnnotationValidator();

		$this->assertSame([], $validator->validate(['x-openregister-dedup' => ['matchRules' => [['method' => 'text', 'weight' => 2]]]]));
		$heavy = $validator->validate(['x-openregister-dedup' => ['matchRules' => [['method' => 'text', 'weight' => 'heavy']]]]);
		$this->assertSame('dedup.bad-weight', $heavy[0]['code']);
		$this->assertSame('dedup.missing-field', $validator->validate(['x-openregister-dedup' => ['matchRules' => [['method' => 'exact']]]])[0]['code']);
	}//end testTheValidatorAcceptsATextRuleWithoutAField()

	/**
	 * A text rule's weight counts: near-identical files under different titles reach the cut-off only when text weighs more.
	 *
	 * @return void
	 */
	public function testTheTextRuleWeightCounts(): void {
		$letter = NearDuplicateTexts::letter(seed: 7);
		$this->store(fileId: 1, text: $letter);
		$this->store(fileId: 2, text: NearDuplicateTexts::edited(text: $letter, positions: [3]));
		$this->objectFiles = ['a' => [1], 'b' => [2]];
		$objects           = [self::object(uuid: 'a', payload: ['title' => 'Besluit']), self::object(uuid: 'b', payload: ['title' => 'Anders'])];

		$even = $this->review(rules: [['field' => 'title', 'method' => 'exact'], ['method' => 'text']], objects: $objects);
		$this->assertSame(0, $even['total']);

		$heavy = $this->review(rules: [['field' => 'title', 'method' => 'exact'], ['method' => 'text', 'weight' => 19]], objects: $objects);
		$this->assertSame(1, $heavy['total']);
		$this->assertSame(['text'], $heavy['items'][0]['matchedOn']);
	}//end testTheTextRuleWeightCounts()
}//end class
