<?php

/**
 * The processing activities a configuration declares are seeded as drafts, once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-a-register-import-seeds-every-processing-activity-its-schemas-declare-req-pcs-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr;

use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Service\Gdpr\ProcessingCatalogueSeeder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Seeds from schema blocks, register `activities` lists and `configuration` blocks.
 */
class ProcessingCatalogueSeederTest extends TestCase {

	/**
	 * The record of processing.
	 *
	 * @var VerwerkingsactiviteitMapperInterface&MockObject
	 */
	private VerwerkingsactiviteitMapperInterface&MockObject $mapper;

	/**
	 * The activities the seeder inserted.
	 *
	 * @var list<Verwerkingsactiviteit>
	 */
	private array $inserted = [];

	/**
	 * A seeder over a record that holds the given codes.
	 *
	 * @param list<string> $existing The codes the record already holds.
	 *
	 * @return ProcessingCatalogueSeeder
	 */
	private function seeder(array $existing = []): ProcessingCatalogueSeeder {
		$this->inserted = [];
		$this->mapper = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$this->mapper->method('findByCode')->willReturnCallback(
			static function (string $code) use ($existing): ?Verwerkingsactiviteit {
				if (in_array(needle: $code, haystack: $existing, strict: true) === true) {
					return new Verwerkingsactiviteit();
				}

				return null;
			}
		);
		$this->mapper->method('insert')->willReturnCallback(
			function (Verwerkingsactiviteit $activity): Verwerkingsactiviteit {
				$this->inserted[] = $activity;
				return $activity;
			}
		);

		return new ProcessingCatalogueSeeder(mapper: $this->mapper, logger: $this->createMock(LoggerInterface::class));
	}//end seeder()

	/**
	 * A schema block that carries a code is one entry, written as a draft with its Art. 30 fields.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-register-import-seeds-the-app-s-catalogue-as-drafts
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-an-apps-declared-activities-reach-the-record-as-drafts
	 *
	 * @return void
	 */
	public function testASchemaBlockWithACodeIsSeededAsADraft(): void {
		$counts = $this->seeder()->seed(
			data: ['components' => ['schemas' => [
				'GradeEntry' => ['x-openregister-processing' => [
					'code' => 'learniq-assessment-and-results',
					'naam' => 'Assessment and results',
					'doelbinding' => 'Record grades and results.',
					'rechtsgrond' => 'public-task',
					'dataCategories' => ['learnerId', 'markedBy'],
					'retentionReference' => 'selectielijst 2.1',
					'logReads' => true,
					'attribution' => ['default' => 'learniq-assessment-and-results'],
				]],
			]]]
		);

		self::assertSame(['learniq-assessment-and-results'], $counts['created']);
		self::assertCount(1, $this->inserted);
		$activity = $this->inserted[0];
		self::assertSame('learniq-assessment-and-results', $activity->getCode());
		self::assertSame('Assessment and results', $activity->getName());
		self::assertSame('Record grades and results.', $activity->getPurpose());
		self::assertSame('public_task', $activity->getLegalBasis());
		self::assertSame(['learnerId', 'markedBy'], $activity->getPersonalDataCategories());
		self::assertSame('selectielijst 2.1', $activity->getRetentionPeriod());
		self::assertSame('concept', $activity->getStatus());
	}//end testASchemaBlockWithACodeIsSeededAsADraft()

	/**
	 * Many schemas naming one activity write it once; a register `activities` list and a `configuration` block are read too.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-register-import-seeds-the-app-s-catalogue-as-drafts
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-an-apps-declared-activities-reach-the-record-as-drafts
	 *
	 * @return void
	 */
	public function testEveryCodeIsWrittenOnceFromEveryPlaceItCanBeDeclared(): void {
		$block = ['code' => 'act-a', 'naam' => 'A', 'attribution' => ['default' => 'act-a']];
		$counts = $this->seeder()->seed(
			data: ['components' => [
				'registers' => ['r' => ['x-openregister-processing' => ['activities' => [['code' => 'act-b', 'name' => 'B', 'legalBasis' => 'consent']]]]],
				'schemas' => [
					's1' => ['x-openregister-processing' => $block],
					's2' => ['x-openregister-processing' => $block],
					's3' => ['configuration' => ['x-openregister-processing' => ['code' => 'act-c']]],
					's4' => ['x-openregister-processing' => ['attribution' => ['default' => 'act-a']]],
					's5' => ['title' => 'No processing'],
				],
			]]
		);

		self::assertSame(['act-b', 'act-a', 'act-c'], $counts['created']);
		self::assertSame(['B', 'A', 'act-c'], array_map(static fn (Verwerkingsactiviteit $a): ?string => $a->getName(), $this->inserted));
		self::assertSame('consent', $this->inserted[0]->getLegalBasis());
	}//end testEveryCodeIsWrittenOnceFromEveryPlaceItCanBeDeclared()

	/**
	 * An activity the record already holds is never touched, so an officer's edits survive a re-import.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-re-import-never-overwrites-privacy-officer-edits
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-re-import-leaves-a-privacy-officers-edits-alone
	 *
	 * @return void
	 */
	public function testAnExistingActivityIsKeptAsItIs(): void {
		$seeder = $this->seeder(existing: ['act-a']);
		$this->mapper->expects($this->never())->method('update');

		$block  = ['code' => 'act-a', 'naam' => 'Other text'];
		$counts = $seeder->seed(data: ['components' => ['schemas' => ['s' => ['x-openregister-processing' => $block]]]]);

		self::assertSame([], $counts['created']);
		self::assertSame(['act-a'], $counts['kept']);
		self::assertSame([], $this->inserted);
	}//end testAnExistingActivityIsKeptAsItIs()

	/**
	 * A legal basis outside the record's vocabulary is left empty, never stored as declared.
	 *
	 * @return void
	 */
	public function testAnUnknownLegalBasisIsLeftEmpty(): void {
		$block = ['code' => 'act-a', 'rechtsgrond' => 'marketing'];
		$this->seeder()->seed(data: ['components' => ['schemas' => ['s' => ['x-openregister-processing' => $block]]]]);

		self::assertNull($this->inserted[0]->getLegalBasis());
	}//end testAnUnknownLegalBasisIsLeftEmpty()

	/**
	 * A retention that is a sentence goes to the description; a period stays a period.
	 *
	 * @return void
	 */
	public function testARetentionSentenceIsKeptInTheDescription(): void {
		$sentence = 'not declared (Credential carries no x-openregister-archival annotation; align with the selectielijst)';
		$this->seeder()->seed(data: ['components' => ['schemas' => [
			's1' => ['x-openregister-processing' => ['code' => 'act-a', 'retentionReference' => $sentence]],
			's2' => ['x-openregister-processing' => ['code' => 'act-b', 'bewaartermijn' => 'P7Y']],
		]]]);

		self::assertNull($this->inserted[0]->getRetentionPeriod());
		self::assertSame('Retention: '.$sentence, $this->inserted[0]->getDescription());
		self::assertSame('P7Y', $this->inserted[1]->getRetentionPeriod());
	}//end testARetentionSentenceIsKeptInTheDescription()

	/**
	 * A write that fails is named in the result and the next code is still written.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsCountedAndTheRestGoOn(): void {
		$mapper = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$mapper->method('findByCode')->willReturn(null);
		$mapper->method('insert')->willReturnCallback(
			static function (Verwerkingsactiviteit $activity): Verwerkingsactiviteit {
				if ($activity->getCode() === 'act-a') {
					throw new RuntimeException('database down');
				}

				return $activity;
			}
		);
		$seeder = new ProcessingCatalogueSeeder(mapper: $mapper, logger: $this->createMock(LoggerInterface::class));

		$counts = $seeder->seed(data: ['components' => ['schemas' => [
			's1' => ['x-openregister-processing' => ['code' => 'act-a']],
			's2' => ['x-openregister-processing' => ['code' => 'act-b']],
		]]]);

		self::assertSame(['act-a' => 'database down'], $counts['failed']);
		self::assertSame(['act-b'], $counts['created']);
	}//end testAFailedWriteIsCountedAndTheRestGoOn()
}//end class
