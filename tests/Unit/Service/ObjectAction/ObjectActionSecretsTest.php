<?php

/**
 * Held writeOnly inputs are redacted by key in stored run data, and found
 * in free text and flow state.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\Flow\FlowRunCommit;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamClosure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamRelease::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamHalt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamEntries::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateHandle::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopAdvance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopRouting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStreamStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunWalkServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\SecretCopies::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopAttempts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkLimit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowLastRunRecorder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunKit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunResultWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowStoredContext::class)]
class ObjectActionSecretsTest extends TestCase {

	private const UUID = '2026aaaa-1111-4111-8111-000000002026';

	/**
	 * The stored per-place items lose the named input only.
	 *
	 * @return void
	 */
	public function testStoredPlaceItemsRedactTheInputAndKeepTheSubject(): void {
		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => '2026']);
		try {
			$run = new \OCA\OpenRegister\Db\FlowRun();
			$run->setContext([ObjectActionSecrets::CONTEXT_KEY => $ref]);
			$items = ['hop' => [['json' => ['uuid' => self::UUID, 'code' => '2026', 'inputs' => ['pin' => '2026', 'reason' => 'ok']], 'binary' => []]]];

			$commit = (new ReflectionClass(objectOrClass: FlowRunCommit::class))->newInstanceWithoutConstructor();
			$method = new \ReflectionMethod(objectOrMethod: FlowRunCommit::class, method: 'storedPlaceItems');
			$stored = $method->invoke($commit, $run, $items);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$json = $stored['hop'][0]['json'];
		$this->assertSame(self::UUID, $json['uuid']);
		$this->assertSame(ObjectActionSecrets::REDACTED, $json['inputs']['pin']);
		$this->assertSame('ok', $json['inputs']['reason']);
		$this->assertSame(ObjectActionSecrets::REDACTED, $json['code'], 'a copy is redacted too');
	}//end testStoredPlaceItemsRedactTheInputAndKeepTheSubject()

	/**
	 * An error text loses a held value where it stands as a whole token, with
	 * punctuation as a boundary; a run of letters and digits (a uuid) is not cut.
	 *
	 * @return void
	 */
	public function testErrorTextReplacesWholeTokensOnly(): void {
		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => '2026']);
		try {
			$text = (new ObjectActionSecrets())->redactText(text: 'PIN-2026 for user_2026 refused, ref ' . self::UUID, ref: $ref);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertSame('PIN-[redacted] for user_[redacted] refused, ref ' . self::UUID, $text);
	}//end testErrorTextReplacesWholeTokensOnly()

	/**
	 * A whole-string copy is redacted; a number equal to a STRING secret, timestamps, uuids and a short secret are not.
	 *
	 * @return void
	 */
	public function testCopiesAreRedactedWholeStringsOnly(): void {
		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => '2026', 'digit' => '1']);
		try {
			$data = (new ObjectActionSecrets())->redactCopies(
				data: ['json' => ['code' => '2026', 'created' => '2026-10-30T10:00:00+00:00', 'uuid' => self::UUID, 'n' => '1', 'count' => 2026]],
				ref: $ref
			);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertSame(
			['code' => '[redacted]', 'created' => '2026-10-30T10:00:00+00:00', 'uuid' => self::UUID, 'n' => '1', 'count' => 2026],
			$data['json']
		);
	}//end testCopiesAreRedactedWholeStringsOnly()

	/**
	 * A numeric input copied as a number is redacted; a short counter is not.
	 *
	 * @return void
	 */
	public function testNumericCopiesAreRedacted(): void {
		$ref = (new ObjectActionSecrets())->hold(values: ['n' => 123456, 'digit' => 1]);
		try {
			$data = (new ObjectActionSecrets())->redactCopies(data: ['num' => 123456, 'float' => 123456.0, 'count' => 1, 'text' => '123456'], ref: $ref);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertSame(['num' => '[redacted]', 'float' => '[redacted]', 'count' => 1, 'text' => '[redacted]'], $data);
	}//end testNumericCopiesAreRedacted()

	/**
	 * Flow state keeps its other values; only a copied secret is replaced.
	 *
	 * @return void
	 */
	public function testFlowStateIsRedactedValueByValue(): void {
		$stored = null;
		$states = $this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class);
		$states->method('put')->willReturnCallback(
			static function (string $flowId, array $state) use (&$stored): \OCA\OpenRegister\Db\FlowState {
				$stored = $state;
				return new \OCA\OpenRegister\Db\FlowState();
			}
		);
		$runs = $this->createMock(\OCA\OpenRegister\Db\FlowRunMapper::class);
		$runs->method('update')->willReturnArgument(0);
		$service = new \OCA\OpenRegister\Service\Flow\FlowRunService(
			stores: new \OCA\OpenRegister\Service\Flow\FlowRunStores(mapper: $runs, stateMapper: $states),
			walk: new \OCA\OpenRegister\Service\Flow\FlowRunWalkServices(engine: $this->createMock(\OCA\OpenRegister\Service\Flow\FlowEngine::class), registry: $this->createMock(\OCA\OpenRegister\Service\Flow\FlowNodeRegistry::class)),
			logger: $this->createMock(\Psr\Log\LoggerInterface::class),
			container: $this->createMock(\Psr\Container\ContainerInterface::class)
		);
		// 'previous' was stored by an earlier run and must come back as loaded.
		$handle = new \OCA\OpenRegister\Service\Flow\FlowStateHandle(values: ['previous' => '2026']);
		$handle->set(key: 'cursor', value: '1');
		$handle->set(key: 'since', value: '2026-10-30T10:00:00+00:00');
		$handle->set(key: 'lastCode', value: '2026');
		$run = new \OCA\OpenRegister\Db\FlowRun();
		$run->setFlowId('f1');

		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => '2026', 'digit' => '1']);
		try {
			$method = new \ReflectionMethod(objectOrMethod: \OCA\OpenRegister\Service\Flow\FlowRunService::class, method: 'kit');
			$result = [
				'status' => \OCA\OpenRegister\Db\FlowRun::STATUS_SUSPENDED,
				'log' => [],
				'items' => [],
				'context' => [ObjectActionSecrets::CONTEXT_KEY => $ref, \OCA\OpenRegister\Service\Flow\FlowStateHandle::CONTEXT_KEY => $handle],
			];
			$method->invoke($service)->records()->resultWriter()->persist(run: $run, result: $result);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertSame(
			['previous' => '2026', 'cursor' => '1', 'since' => '2026-10-30T10:00:00+00:00', 'lastCode' => '[redacted]'],
			$stored
		);
	}//end testFlowStateIsRedactedValueByValue()

	/**
	 * A suspended run's correlation key column never holds a secret.
	 *
	 * @return void
	 */
	public function testTheCorrelationKeyIsReadFromTheRedactedContext(): void {
		$runs = $this->createMock(\OCA\OpenRegister\Db\FlowRunMapper::class);
		$runs->method('update')->willReturnArgument(0);
		$service = new \OCA\OpenRegister\Service\Flow\FlowRunService(
			stores: new \OCA\OpenRegister\Service\Flow\FlowRunStores(mapper: $runs, stateMapper: $this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class)),
			walk: new \OCA\OpenRegister\Service\Flow\FlowRunWalkServices(engine: $this->createMock(\OCA\OpenRegister\Service\Flow\FlowEngine::class), registry: $this->createMock(\OCA\OpenRegister\Service\Flow\FlowNodeRegistry::class)),
			logger: $this->createMock(\Psr\Log\LoggerInterface::class),
			container: $this->createMock(\Psr\Container\ContainerInterface::class)
		);
		$run = new \OCA\OpenRegister\Db\FlowRun();
		$run->setFlowId('f1');

		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => '4321']);
		try {
			$result = [
				'status' => \OCA\OpenRegister\Db\FlowRun::STATUS_SUSPENDED,
				'log' => [],
				'items' => [],
				'context' => [
					ObjectActionSecrets::CONTEXT_KEY => $ref,
					\OCA\OpenRegister\Service\Flow\FlowResumeState::CONTEXT_KEY => new \OCA\OpenRegister\Service\Flow\FlowResumeState(
						byNode: ['wait' => ['correlationKey' => '4321']]
					),
				],
			];
			$method = new \ReflectionMethod(objectOrMethod: \OCA\OpenRegister\Service\Flow\FlowRunService::class, method: 'kit');
			$stored = $method->invoke($service)->records()->resultWriter()->persist(run: $run, result: $result);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertSame(ObjectActionSecrets::REDACTED, $stored->getCorrelationKey());
		// The resume slot itself is the engine's and is stored as it was.
		$this->assertStringContainsString('correlationKey', (string)json_encode(value: $stored->getContext()));
	}//end testTheCorrelationKeyIsReadFromTheRedactedContext()

	/**
	 * With a string PIN "1234", a duration and a resume slot holding 1234 survive.
	 *
	 * @return void
	 */
	public function testEngineNumbersSurviveAStringPin(): void {
		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => '1234']);
		try {
			$data = (new ObjectActionSecrets())->redactCopies(
				data: [
					'log' => [['durationMs' => 1234, 'itemsIn' => 1234]],
					'resumeState' => ['wait' => ['taskId' => 1234, 'note' => '1234']],
					'json' => ['code' => '1234', 'year' => 1234],
				],
				ref: $ref
			);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertSame([['durationMs' => 1234, 'itemsIn' => 1234]], $data['log']);
		$this->assertSame(['wait' => ['taskId' => 1234, 'note' => '1234']], $data['resumeState']);
		$this->assertSame(['code' => '[redacted]', 'year' => 1234], $data['json']);
	}//end testEngineNumbersSurviveAStringPin()

	/**
	 * With an int PIN, a numeric copy is redacted and a resume slot survives.
	 *
	 * @return void
	 */
	public function testAnIntPinCopyIsRedactedAndTheResumeSlotSurvives(): void {
		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => 123456]);
		try {
			$data = (new ObjectActionSecrets())->redactCopies(
				data: ['json' => ['num' => 123456], 'resumeState' => ['wait' => ['taskId' => 123456]]],
				ref: $ref
			);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertSame('[redacted]', $data['json']['num']);
		$this->assertSame(['wait' => ['taskId' => 123456]], $data['resumeState']);
	}//end testAnIntPinCopyIsRedactedAndTheResumeSlotSurvives()
}//end class
