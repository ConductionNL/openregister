<?php

/**
 * JourneyRepeatingCommit: the bundle first, then every list item on its own.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Form\FormSubmission;
use OCA\OpenRegister\Service\Form\FormSubmitServiceInterface;
use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\JourneyRepeatingCommit;
use OCA\OpenRegister\Service\Form\JourneyStepCommit;
use OCA\OpenRegister\Service\Form\JourneyStepInput;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A step with a `forEach` write commits the writes that do not repeat first,
 * then each item of the list answer on its own (REQ-FJR-009, REQ-FJR-010).
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyRepeatingCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyListItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormSubmission::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\FormSubmitter::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FormSubmitRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftOwner::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepInput::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyWriteShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyCommitOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyItemKey::class)]
final class JourneyRepeatingCommitTest extends TestCase {

	private FormSubmitServiceInterface&MockObject $submits;

	private ObjectOperationsInterface&MockObject $objects;

	/** @var list<FormSubmission> */
	private array $submitted = [];

	protected function setUp(): void {
		$this->submits = $this->createMock(FormSubmitServiceInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->submitted = [];
	}//end setUp()

	private function service(): JourneyRepeatingCommit {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new JourneyRepeatingCommit(submits: $this->submits, objects: $this->objects, l10n: $l10n);
	}//end service()

	/**
	 * Records every submission; answers with an id per call, or with what $answer returns.
	 *
	 * @param callable|null $answer fn(FormSubmission, int): array
	 */
	private function recordSubmissions(?callable $answer = null): void {
		$this->submits->method('submit')->willReturnCallback(function (FormSubmission $submission) use ($answer): array {
			$this->submitted[] = $submission;
			$n = count($this->submitted);
			if ($answer !== null) {
				return $answer($submission, $n);
			}

			$as = (string)($submission->writes[0]['as'] ?? 'write0');

			return [
				'reference' => 'ref-' . $n,
				'id' => 'id-' . $n,
				'objects' => [['as' => $as, 'id' => 'id-' . $n]],
			];
		});
	}//end recordSubmissions()

	/** @return list<array<string, mixed>> A bundle write and a repeating line write that hangs under it. */
	private static function bundleAndLines(): array {
		return [
			['as' => 'bundle', 'register' => 'r', 'schema' => 'request', 'mapping' => ['fields' => ['title' => 'title']]],
			[
				'as' => 'line',
				'forEach' => 'lines',
				'register' => 'r',
				'schema' => 'line',
				'bundle' => 'bundle',
				'mapping' => ['fields' => ['amount' => 'item.amount'], 'fixed' => ['request' => ['$write' => 'bundle'], 'note' => 'kept as is']],
			],
		];
	}//end bundleAndLines()

	private static function step(array $writes, array $answers, ?string $reference = null, ?FormSubmitter $submitter = null): JourneyStepCommit {
		return new JourneyStepCommit(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'step-2', answers: $answers, reference: $reference),
			writes: $writes,
			submitter: ($submitter ?? new FormSubmitter())
		);
	}//end step()

	public function testAnyRepeatsOnlyForANonEmptyForEachName(): void {
		$this->assertTrue($this->service()->anyRepeats([['as' => 'a'], ['forEach' => 'lines']]));
		$this->assertFalse($this->service()->anyRepeats([['as' => 'a'], ['forEach' => '  '], ['forEach' => ['lines']]]));
		$this->assertFalse($this->service()->anyRepeats([]));
	}//end testAnyRepeatsOnlyForANonEmptyForEachName()

	public function testTheBundleIsCommittedFirstAndEachItemOnItsOwnUnderIt(): void {
		$this->recordSubmissions();
		$out = $this->service()->commit(self::step(
			writes: self::bundleAndLines(),
			answers: ['title' => 'Order', 'lines' => [['amount' => 3], ['amount' => 5]], 'item.amount' => 'stale']
		));

		$this->assertCount(3, $this->submitted);
		$bundle = $this->submitted[0];
		$this->assertSame('bundle', $bundle->writes[0]['as']);
		$this->assertArrayNotHasKey('item.amount', $bundle->payload, 'item fields come from the item only');
		$this->assertSame([], $bundle->uuids, 'no run reference: no stamped uuids');

		$first = $this->submitted[1];
		$this->assertSame(3, $first->payload['item.amount']);
		$this->assertSame('Order', $first->payload['title']);
		$write = $first->writes[0];
		$this->assertSame('line', $write['as']);
		$this->assertSame('r', $write['register']);
		$this->assertSame('line', $write['schema']);
		$this->assertSame('id-1', $write['mapping']['fixed']['request'], 'the bundle reference becomes its id');
		$this->assertSame('kept as is', $write['mapping']['fixed']['note']);
		foreach (['forEach', 'targetBy', 'targets', 'typeProperty', 'bundle'] as $key) {
			$this->assertArrayNotHasKey($key, $write);
		}

		$this->assertSame(5, $this->submitted[2]->payload['item.amount']);

		$this->assertSame('ref-1', $out['reference']);
		$this->assertSame('id-1', $out['id']);
		$this->assertSame([['as' => 'bundle', 'id' => 'id-1']], $out['objects']);
		$this->assertTrue($out['complete']);
		$this->assertSame(
			[
				['write' => 'line', 'index' => 0, 'status' => 'written', 'id' => 'id-2', 'reference' => 'ref-2'],
				['write' => 'line', 'index' => 1, 'status' => 'written', 'id' => 'id-3', 'reference' => 'ref-3'],
			],
			$out['items']
		);
	}//end testTheBundleIsCommittedFirstAndEachItemOnItsOwnUnderIt()

	public function testAReferenceToAWriteNotInTheFirstCommitIsLeftAsWritten(): void {
		$this->recordSubmissions();
		$writes = self::bundleAndLines();
		$writes[1]['mapping']['fixed'] = [
			'request' => ['$write' => 'elsewhere'],
			'pair' => ['$write' => 'bundle', 'x' => 1],
			'numbered' => ['$write' => 1],
			'other' => ['bundle' => 'bundle'],
		];
		$this->service()->commit(self::step(writes: $writes, answers: ['lines' => [['amount' => 1]]]));

		$fixed = $this->submitted[1]->writes[0]['mapping']['fixed'];
		$this->assertSame(['$write' => 'elsewhere'], $fixed['request']);
		$this->assertSame(['$write' => 'bundle', 'x' => 1], $fixed['pair'], 'only a one-key {$write} is a reference');
		$this->assertSame(['$write' => 1], $fixed['numbered'], 'a reference names a write by its string name');
		$this->assertSame(['bundle' => 'bundle'], $fixed['other'], 'a one-key object without $write is a plain value');
	}//end testAReferenceToAWriteNotInTheFirstCommitIsLeftAsWritten()

	public function testEachItemGoesToItsOwnValuesTargetWithItsTypeValue(): void {
		$this->recordSubmissions();
		$writes = [[
			'as' => 'party',
			'forEach' => 'parties',
			'targetBy' => 'kind',
			'typeProperty' => 'type',
			'targets' => [
				'person' => ['register' => 'brp', 'schema' => 'person', 'typeValue' => 'natural'],
				'company' => ['register' => 'kvk', 'schema' => 'company', 'typeValue' => 'legal', 'typeProperty' => 'form'],
				'nothing' => ['register' => 'x', 'schema' => '  '],
			],
			'mapping' => ['fields' => ['name' => 'item.name']],
		]];
		$out = $this->service()->commit(self::step(
			writes: $writes,
			answers: ['parties' => [
				['kind' => 'person', 'name' => 'Sanne'],
				['kind' => 'company', 'name' => 'Bakkerij'],
				['kind' => 'animal', 'name' => 'Rex'],
				['kind' => 'nothing', 'name' => 'Leeg'],
				['kind' => ['person'], 'name' => 'Lijst'],
			]]
		));

		$this->assertCount(2, $this->submitted, 'only the items with a destination are submitted');
		$person = $this->submitted[0]->writes[0];
		$this->assertSame(['brp', 'person'], [$person['register'], $person['schema']]);
		$this->assertSame(['type' => 'natural'], $person['mapping']['fixed']);
		$company = $this->submitted[1]->writes[0];
		$this->assertSame(['kvk', 'company'], [$company['register'], $company['schema']]);
		$this->assertSame(['form' => 'legal'], $company['mapping']['fixed'], "the target's typeProperty wins over the write's");

		$this->assertFalse($out['complete']);
		$this->assertNull($out['reference'], 'no write that does not repeat: no first commit');
		$this->assertNull($out['id']);
		$this->assertSame([], $out['objects']);
		$statuses = array_column($out['items'], 'status', 'index');
		$this->assertSame([0 => 'written', 1 => 'written', 2 => 'refused', 3 => 'refused', 4 => 'refused'], $statuses);
		$refused = $out['items'][2];
		$this->assertSame(422, $refused['code']);
		$this->assertSame('This item has no destination for its value.', $refused['message']);
		$this->assertSame([['field' => 'kind', 'code' => 'item-target-missing', 'message' => 'This item has no destination for its value.']], $refused['findings']);
	}//end testEachItemGoesToItsOwnValuesTargetWithItsTypeValue()

	public function testATypeValueWithoutATypePropertyIsNotWritten(): void {
		$this->recordSubmissions();
		$writes = [[
			'forEach' => 'parties',
			'targetBy' => 'kind',
			'targets' => ['person' => ['register' => 'brp', 'schema' => 'person', 'typeValue' => 'natural']],
			'mapping' => [],
		]];
		$out = $this->service()->commit(self::step(writes: $writes, answers: ['parties' => [['kind' => 'person']]]));

		$write = $this->submitted[0]->writes[0];
		$this->assertArrayNotHasKey('fixed', $write['mapping']);
		$this->assertSame('write0', $write['as'], 'an unnamed write is named by its position');
		$this->assertSame('write0', $out['items'][0]['write']);
	}//end testATypeValueWithoutATypePropertyIsNotWritten()

	public function testATypePropertyWithoutATypeValueWritesNoEmptyType(): void {
		$this->recordSubmissions();
		$writes = [[
			'as' => 'party',
			'forEach' => 'parties',
			'targetBy' => 'kind',
			'typeProperty' => 'type',
			'targets' => ['person' => ['register' => 'brp', 'schema' => 'person']],
			'mapping' => ['fixed' => ['source' => 'form']],
		]];
		$this->service()->commit(self::step(writes: $writes, answers: ['parties' => [['kind' => 'person']]]));

		$this->assertSame(['source' => 'form'], $this->submitted[0]->writes[0]['mapping']['fixed']);
	}//end testATypePropertyWithoutATypeValueWritesNoEmptyType()

	public function testARefusedItemIsReportedByItsIndexAndTheOthersStay(): void {
		$this->recordSubmissions(function (FormSubmission $submission, int $n): array {
			if (($submission->payload['item.amount'] ?? null) === -1) {
				throw new FormSubmitRefusedException('Amount must be positive.', 400, [['field' => 'amount', 'code' => 'minimum']]);
			}

			return ['reference' => 'ref-' . $n, 'id' => 'id-' . $n, 'objects' => [['as' => 'bundle', 'id' => 'id-' . $n]]];
		});
		$out = $this->service()->commit(self::step(
			writes: self::bundleAndLines(),
			answers: ['lines' => [['amount' => 2], ['amount' => -1], ['amount' => 4]]]
		));

		$this->assertCount(4, $this->submitted, 'the item after the refused one is still committed');
		$this->assertFalse($out['complete']);
		$this->assertSame(
			['write' => 'line', 'index' => 1, 'status' => 'refused', 'code' => 400, 'message' => 'Amount must be positive.', 'findings' => [['field' => 'amount', 'code' => 'minimum']]],
			$out['items'][1]
		);
		$this->assertSame('written', $out['items'][2]['status']);
	}//end testARefusedItemIsReportedByItsIndexAndTheOthersStay()

	public function testAListAnswerThatIsNoListOfItemsIsRefusedBeforeAnythingIsWritten(): void {
		$this->submits->expects($this->never())->method('submit');
		$writes = [
			['as' => 'bundle', 'register' => 'r', 'schema' => 's'],
			['as' => 'a', 'forEach' => 'plain', 'register' => 'r', 'schema' => 's'],
			['as' => 'b', 'forEach' => ' keyed ', 'register' => 'r', 'schema' => 's'],
			['as' => 'c', 'forEach' => 'scalars', 'register' => 'r', 'schema' => 's'],
			['as' => 'd', 'forEach' => 'fine', 'register' => 'r', 'schema' => 's'],
		];

		try {
			$this->service()->commit(self::step(
				writes: $writes,
				answers: ['plain' => 'text', 'keyed' => ['x' => ['a' => 1]], 'scalars' => [['a' => 1], 2], 'fine' => [['a' => 1]]]
			));
			$this->fail('expected a refusal');
		} catch (FormSubmitRefusedException $refused) {
			$this->assertSame(422, $refused->getStatus());
			$this->assertSame('Some answers are not lists of items.', $refused->getMessage());
			$this->assertSame(['plain', 'keyed', 'scalars'], array_column($refused->getFindings(), 'field'));
			$this->assertSame('not-a-list', $refused->getFindings()[0]['code']);
			$this->assertSame('The answer keyed has to be a list of items.', $refused->getFindings()[1]['message']);
		}
	}//end testAListAnswerThatIsNoListOfItemsIsRefusedBeforeAnythingIsWritten()

	public function testAnAbsentListAnswerHasNoItems(): void {
		$this->recordSubmissions();
		$out = $this->service()->commit(self::step(writes: self::bundleAndLines(), answers: ['title' => 'Only the bundle']));

		$this->assertCount(1, $this->submitted);
		$this->assertSame([], $out['items']);
		$this->assertTrue($out['complete']);
	}//end testAnAbsentListAnswerHasNoItems()

	public function testWithARunReferenceEveryObjectIsStampedWithADerivedUuid(): void {
		$this->objects->method('find')->willReturn(null);
		$this->recordSubmissions();
		$this->service()->commit(self::step(writes: self::bundleAndLines(), answers: ['lines' => [['amount' => 1], ['amount' => 2]]], reference: 'draft-9'));

		$v8 = '/^[0-9a-f]{8}-[0-9a-f]{4}-8[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';
		$bundleUuid = $this->submitted[0]->uuids['bundle'];
		$this->assertMatchesRegularExpression($v8, $bundleUuid);
		$item0 = $this->submitted[1]->uuids['line'];
		$item1 = $this->submitted[2]->uuids['line'];
		$this->assertMatchesRegularExpression($v8, $item0);
		$this->assertCount(3, array_unique([$bundleUuid, $item0, $item1]), 'every object its own uuid');

		$expected = hash('sha256', implode("\n", ['journey-item', 'journey-1', 'step-2', 'anonymous', 'draft-9', 'line', '1']));
		$this->assertSame(substr($expected, 0, 8), substr($item1, 0, 8));
		$this->assertSame(substr($expected, 20, 12), substr($item1, 24, 12));

		// The same run asked again gives the same uuids.
		$this->submitted = [];
		$this->setUp();
		$this->objects->method('find')->willReturn(null);
		$this->recordSubmissions();
		$this->service()->commit(self::step(writes: self::bundleAndLines(), answers: ['lines' => [['amount' => 1], ['amount' => 2]]], reference: 'draft-9'));
		$this->assertSame($bundleUuid, $this->submitted[0]->uuids['bundle']);
		$this->assertSame($item1, $this->submitted[2]->uuids['line']);
	}//end testWithARunReferenceEveryObjectIsStampedWithADerivedUuid()

	public function testTheStampDependsOnWhoRunsIt(): void {
		$this->objects->method('find')->willReturn(null);
		$this->recordSubmissions();
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('sanne');
		$writes = [['as' => 'bundle', 'register' => 'r', 'schema' => 's']];
		$service = $this->service();

		$service->commit(self::step(writes: $writes, answers: [], reference: 'k', submitter: new FormSubmitter(subject: $user)));
		$service->commit(self::step(writes: $writes, answers: [], reference: 'k', submitter: new FormSubmitter(owner: DraftOwner::scoped(scope: 'portal', reference: 'abc'))));
		$service->commit(self::step(writes: $writes, answers: [], reference: 'k'));

		$uuids = array_map(static fn (FormSubmission $s): string => $s->uuids['bundle'], $this->submitted);
		$this->assertCount(3, array_unique($uuids));
		$userHash = hash('sha256', implode("\n", ['journey-item', 'journey-1', 'step-2', 'user:sanne', 'k', 'bundle', 'once']));
		$this->assertSame(substr($userHash, 0, 8), substr($uuids[0], 0, 8));
		$ownerHash = hash('sha256', implode("\n", ['journey-item', 'journey-1', 'step-2', 'owner:' . DraftOwner::scoped(scope: 'portal', reference: 'abc')->value(), 'k', 'bundle', 'once']));
		$this->assertSame(substr($ownerHash, 0, 8), substr($uuids[1], 0, 8));
	}//end testTheStampDependsOnWhoRunsIt()

	public function testAResubmitKeepsWhatThisRunWroteAndWritesOnlyWhatIsMissing(): void {
		$present = [];
		$this->objects->method('find')->willReturnCallback(function (int|string $id) use (&$present): ?ObjectEntity {
			if (in_array($id, $present, true) === true) {
				return $this->createMock(ObjectEntity::class);
			}

			if ($id === 'boom') {
				throw new RuntimeException('unreachable');
			}

			return null;
		});
		$this->recordSubmissions();
		$service = $this->service();
		$step = self::step(writes: self::bundleAndLines(), answers: ['lines' => [['amount' => 1], ['amount' => 2]]], reference: 'run-1');

		$service->commit($step);
		$bundle = $this->submitted[0]->uuids['bundle'];
		$item0 = $this->submitted[1]->uuids['line'];
		$item1 = $this->submitted[2]->uuids['line'];

		// The bundle and the first item were written; the second item was not.
		$present = [$bundle, $item0];
		$this->submitted = [];
		$out = $service->commit($step);

		$this->assertCount(1, $this->submitted, 'only the missing item is written again');
		$this->assertSame(['line' => $item1], $this->submitted[0]->uuids);
		$this->assertSame($bundle, $this->submitted[0]->writes[0]['mapping']['fixed']['request'], 'the kept bundle is referenced by its uuid');
		$this->assertSame($bundle, $out['reference']);
		$this->assertSame($bundle, $out['id']);
		$this->assertSame([['as' => 'bundle', 'id' => $bundle, 'reference' => $bundle, 'status' => 'kept']], $out['objects']);
		$this->assertSame(['write' => 'line', 'index' => 0, 'status' => 'kept', 'id' => $item0, 'reference' => $item0], $out['items'][0]);
		$this->assertSame('written', $out['items'][1]['status']);
		$this->assertTrue($out['complete']);
	}//end testAResubmitKeepsWhatThisRunWroteAndWritesOnlyWhatIsMissing()

	public function testTheFirstCommitIsRedoneWhenOneOfItsObjectsIsMissingOrCannotBeRead(): void {
		$this->objects->method('find')->willReturnCallback(function (int|string $id): ?ObjectEntity {
			static $calls = 0;
			$calls++;
			if ($calls === 1) {
				return $this->createMock(ObjectEntity::class);
			}

			throw new RuntimeException('database gone');
		});
		$this->recordSubmissions();
		$writes = [['as' => 'a', 'register' => 'r', 'schema' => 's'], ['as' => 'b', 'register' => 'r', 'schema' => 's']];
		$out = $this->service()->commit(self::step(writes: $writes, answers: [], reference: 'run-2'));

		$this->assertCount(1, $this->submitted, 'one of two found is not all: both are submitted together');
		$this->assertSame(['a', 'b'], array_keys($this->submitted[0]->uuids));
		$this->assertCount(2, $this->submitted[0]->writes);
		$this->assertSame('id-1', $out['id']);
	}//end testTheFirstCommitIsRedoneWhenOneOfItsObjectsIsMissingOrCannotBeRead()

	public function testAFirstCommitWithoutAnAnswerKeysGivesNulls(): void {
		$this->recordSubmissions(static fn (): array => []);
		$out = $this->service()->commit(self::step(writes: self::bundleAndLines(), answers: ['lines' => [['amount' => 1]]]));

		$this->assertNull($out['reference']);
		$this->assertNull($out['id']);
		$this->assertSame([], $out['objects']);
		$this->assertSame(['write' => 'line', 'index' => 0, 'status' => 'written', 'id' => null, 'reference' => null], $out['items'][0]);
		$this->assertSame(['$write' => 'bundle'], $this->submitted[1]->writes[0]['mapping']['fixed']['request'], 'no bundle id to put in');
	}//end testAFirstCommitWithoutAnAnswerKeysGivesNulls()
}//end class
