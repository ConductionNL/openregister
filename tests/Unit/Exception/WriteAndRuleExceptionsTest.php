<?php

/**
 * Seven exceptions of the write and rule paths: an external DBAL write, an
 * unevaluable default expression, a stopped slug backfill, a refused
 * condition, a property vocabulary refusal, a condition group and a decision
 * evaluation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\ConditionGroupException;
use OCA\OpenRegister\Exception\SlugBackfillWriteException;
use OCA\OpenRegister\Service\Dmn\DecisionEvaluationException;
use OCA\OpenRegister\Service\ObjectSource\DbalWriteException;
use OCA\OpenRegister\Service\Rules\ConditionRefusedException;
use OCA\OpenRegister\Service\Rules\ExpressionDefaultException;
use OCA\OpenRegister\Service\Rules\ExpressionDefaultResolver;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each exception's sentence, status and named parts, tested on the exception
 * itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class WriteAndRuleExceptionsTest extends TestCase {

	/**
	 * SQLSTATE codes with the status and sentence the external write answers.
	 *
	 * @return array<string, array{0: string, 1: int, 2: string}>
	 */
	public static function sqlStates(): array {
		return [
			'unique'               => ['23505', 409, 'A unique constraint on the external table was violated.'],
			'foreign key'          => ['23503', 409, 'A foreign-key constraint on the external table was violated.'],
			'not null'             => ['23502', 422, 'A required (not-null) column on the external table was not provided.'],
			'check'                => ['23514', 422, 'A check constraint on the external table was violated.'],
			'data exception class' => ['22P02', 422, 'A value did not match the external column type.'],
			'numeric out of range' => ['22003', 422, 'A value did not match the external column type.'],
			'other integrity code' => ['23000', 502, 'The external database rejected the write.'],
			'connection'           => ['08006', 502, 'The external database rejected the write.'],
			'empty'                => ['', 502, 'The external database rejected the write.'],
		];
	}//end sqlStates()

	/**
	 * Constraint violations are the caller's (409/422), a data exception is a
	 * 422, anything else the external database's (502); the driver's error
	 * stays the previous exception.
	 *
	 * @param string $sqlState The SQLSTATE.
	 * @param int    $status   The status answered.
	 * @param string $message  The sentence answered.
	 *
	 * @return void
	 */
	#[DataProvider('sqlStates')]
	public function testASqlStateMapsToItsStatusAndSentence(string $sqlState, int $status, string $message): void {
		$driver    = new RuntimeException('SQLSTATE['.$sqlState.']');
		$exception = DbalWriteException::fromSqlState($sqlState, $driver);

		$this->assertSame($status, $exception->getStatusCode());
		$this->assertSame($message, $exception->getMessage());
		$this->assertSame($driver, $exception->getPrevious());
	}//end testASqlStateMapsToItsStatusAndSentence()

	/**
	 * A plain external write refusal is a 422 by default.
	 *
	 * @return void
	 */
	public function testAPlainWriteRefusalIsA422(): void {
		$this->assertSame(422, (new DbalWriteException('Unknown column.'))->getStatusCode());
		$this->assertSame(400, (new DbalWriteException('Bad.', 400))->getStatusCode());
	}//end testAPlainWriteRefusalIsA422()

	/**
	 * An unevaluable default expression is a 422 naming the property, with
	 * the unevaluable code in its structured form.
	 *
	 * @return void
	 */
	public function testAnUnevaluableDefaultNamesItsProperty(): void {
		$exception = new ExpressionDefaultException('termijn', 'ontvangstdatum is not set.');

		$this->assertSame(422, $exception->getCode());
		$this->assertSame('termijn', $exception->getProperty());
		$this->assertSame(
			['code' => ExpressionDefaultResolver::CODE_UNEVALUABLE, 'property' => 'termijn', 'message' => 'ontvangstdatum is not set.'],
			$exception->toArray()
		);
	}//end testAnUnevaluableDefaultNamesItsProperty()

	/**
	 * A stopped backfill counts what it wrote and skipped and carries the
	 * cause's message and the cause itself.
	 *
	 * @return void
	 */
	public function testAStoppedBackfillCountsWhatItDid(): void {
		$cause     = new RuntimeException('deadlock detected');
		$exception = new SlugBackfillWriteException(12, 3, $cause);

		$this->assertSame('The slug backfill stopped after 12 written and 3 skipped slug(s): deadlock detected', $exception->getMessage());
		$this->assertSame(12, $exception->getApplied());
		$this->assertSame(3, $exception->getSkipped());
		$this->assertSame($cause, $exception->getPrevious());
	}//end testAStoppedBackfillCountsWhatItDid()

	/**
	 * A refused condition is a 422 naming the condition and why.
	 *
	 * @return void
	 */
	public function testARefusedConditionNamesItAndWhy(): void {
		$exception = new ConditionRefusedException('isOverdue', 'unknown property "deadline"');

		$this->assertSame(422, $exception->getCode());
		$this->assertSame('[Rules] condition "isOverdue" could not be resolved: unknown property "deadline"', $exception->getMessage());
		$this->assertSame('isOverdue', $exception->getConditionName());
		$this->assertSame('unknown property "deadline"', $exception->getWhy());
	}//end testARefusedConditionNamesItAndWhy()

	/**
	 * A vocabulary refusal keeps its errors, none by default; one error is
	 * its place with the message added.
	 *
	 * @return void
	 */
	public function testAVocabularyRefusalKeepsItsErrors(): void {
		$this->assertSame([], (new PropertyVocabularyException('Refused.'))->getErrors());

		$refusal = new class('Refused.', [['property' => 'status', 'message' => 'Unknown term.']]) extends PropertyVocabularyException {

			/**
			 * Expose the one-error helper.
			 *
			 * @param string               $message The message.
			 * @param array<string, mixed> $where   The place.
			 *
			 * @return list<array<string, mixed>>
			 */
			public static function one(string $message, array $where): array {
				return self::oneError($message, $where);
			}//end one()
		};

		$this->assertSame([['property' => 'status', 'message' => 'Unknown term.']], $refusal->getErrors());
		$this->assertSame([['property' => 'status', 'term' => 'open', 'message' => 'Unknown term.']], $refusal::one('Unknown term.', ['property' => 'status', 'term' => 'open']));
	}//end testAVocabularyRefusalKeepsItsErrors()

	/**
	 * A condition-group refusal answers its message and path.
	 *
	 * @return void
	 */
	public function testAConditionGroupRefusalNamesItsPath(): void {
		$exception = new ConditionGroupException('A group needs at least one condition.', 'rules.0.all');

		$this->assertSame('rules.0.all', $exception->getPath());
		$this->assertSame(['error' => 'A group needs at least one condition.', 'path' => 'rules.0.all'], $exception->toResponseBody());
	}//end testAConditionGroupRefusalNamesItsPath()

	/**
	 * A decision evaluation failure is its error code, with details.
	 *
	 * @return void
	 */
	public function testADecisionFailureIsItsErrorCode(): void {
		$exception = new DecisionEvaluationException('dmn-no-rule-matched', ['inputs' => ['leeftijd' => 17]]);

		$this->assertSame('dmn-no-rule-matched', $exception->getErrorCode());
		$this->assertSame('dmn-no-rule-matched', $exception->getMessage());
		$this->assertSame(['inputs' => ['leeftijd' => 17]], $exception->getDetails());
		$this->assertSame([], (new DecisionEvaluationException('dmn-invalid'))->getDetails());
	}//end testADecisionFailureIsItsErrorCode()
}//end class
