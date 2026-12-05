<?php

/**
 * Nine exceptions that carry a detail beside their message: encrypted-field
 * filter and sort refusals, merge refusals, a handoff, a unique hint, a
 * required review, an office open refusal and a record closed to entries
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

use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Exception\EncryptedFieldSortException;
use OCA\OpenRegister\Exception\EntriesClosedException;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Exception\MergeDecisionException;
use OCA\OpenRegister\Exception\MergeNotFullyReadableException;
use OCA\OpenRegister\Exception\NoteWriteRefusedException;
use OCA\OpenRegister\Exception\OfficeOpenRefusedException;
use OCA\OpenRegister\Exception\ReviewRequiredException;
use OCA\OpenRegister\Exception\UniqueHintException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each exception's message, code and carried detail, tested on the exception
 * itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class CarriedDetailExceptionsTest extends TestCase {

	/**
	 * The filter refusal names the property and its reason; the sort
	 * refusal, a subclass, keeps that shape with its own sentence and reason.
	 *
	 * @return void
	 */
	public function testEncryptedFieldRefusalsNameThePropertyAndTheirReason(): void {
		$previous = new RuntimeException('facet');
		$filter   = new EncryptedFieldFilterException('bsn', previous: $previous);

		$this->assertSame('Property "bsn" is encrypted at rest and cannot be filtered, searched or faceted server-side.', $filter->getMessage());
		$this->assertSame('encrypted-field-not-filterable', $filter->getReason());
		$this->assertSame('bsn', $filter->getProperty());
		$this->assertSame(400, $filter->getCode());
		$this->assertSame($previous, $filter->getPrevious());

		$sort = new EncryptedFieldSortException('bsn');

		$this->assertInstanceOf(EncryptedFieldFilterException::class, $sort);
		$this->assertSame('Property "bsn" is encrypted at rest and cannot be sorted on.', $sort->getMessage());
		$this->assertSame('encrypted-field-not-sortable', $sort->getReason());
	}//end testEncryptedFieldRefusalsNameThePropertyAndTheirReason()

	/**
	 * Both merge refusals list their properties re-indexed; an unreadable
	 * merge is a 403 and a mismatched decision a 422, each with a default
	 * sentence.
	 *
	 * @return void
	 */
	public function testMergeRefusalsListTheirPropertiesReindexed(): void {
		$unreadable = new MergeNotFullyReadableException(properties: ['a' => 'bsn', 'b' => 'iban']);

		$this->assertSame(403, $unreadable->getCode());
		$this->assertSame('This merge touches properties you may not read.', $unreadable->getMessage());
		$this->assertSame(['bsn', 'iban'], $unreadable->getProperties());

		$decision = new MergeDecisionException(properties: [3 => 'naam']);

		$this->assertSame(422, $decision->getCode());
		$this->assertSame('The decision map does not match the preview.', $decision->getMessage());
		$this->assertSame(['naam'], $decision->getProperties());
		$this->assertSame([], (new MergeDecisionException('Other.'))->getProperties());
	}//end testMergeRefusalsListTheirPropertiesReindexed()

	/**
	 * A handoff refusal keeps its error code apart from its sentence.
	 *
	 * @return void
	 */
	public function testAHandoffRefusalKeepsItsErrorCode(): void {
		$previous  = new RuntimeException('no provider');
		$exception = new HandoffException(HandoffException::PROVIDER_UNAVAILABLE, 'No app takes this handoff now.', $previous);

		$this->assertSame('handoff-provider-unavailable', $exception->getErrorCode());
		$this->assertSame('No app takes this handoff now.', $exception->getMessage());
		$this->assertSame(0, $exception->getCode());
		$this->assertSame($previous, $exception->getPrevious());
	}//end testAHandoffRefusalKeepsItsErrorCode()

	/**
	 * A unique-hint refusal is a 422 with a default sentence and its errors
	 * re-indexed.
	 *
	 * @return void
	 */
	public function testAUniqueHintRefusalIsA422(): void {
		$exception = new UniqueHintException(errors: ['x' => ['hint' => 'kenmerk']]);

		$this->assertSame(422, $exception->getCode());
		$this->assertSame('x-openregister-unique-hint names a property this schema does not declare.', $exception->getMessage());
		$this->assertSame([['hint' => 'kenmerk']], $exception->getErrors());
	}//end testAUniqueHintRefusalIsA422()

	/**
	 * A required review answers the refusal with its reason and how many
	 * entities are undecided.
	 *
	 * @return void
	 */
	public function testARequiredReviewAnswersItsRefusal(): void {
		$exception = new ReviewRequiredException(ReviewRequiredException::UNDECIDED_ENTITIES, 4, 'Decide the 4 open entities first.');

		$this->assertSame(
			['error' => 'review-required', 'reason' => 'undecided-entities', 'undecided' => 4, 'message' => 'Decide the 4 open entities first.'],
			$exception->toRefusal()
		);
		$this->assertSame(ReviewRequiredException::SAME_PERSON, (new ReviewRequiredException(ReviewRequiredException::SAME_PERSON, 0, 'x'))->reason);
	}//end testARequiredReviewAnswersItsRefusal()

	/**
	 * An office open refusal is its HTTP status, as status and code.
	 *
	 * @return void
	 */
	public function testAnOfficeOpenRefusalIsItsStatus(): void {
		$exception = new OfficeOpenRefusedException(OfficeOpenRefusedException::UNSUPPORTED_TYPE, 'This file type does not open in the office editor.');

		$this->assertSame(415, $exception->getHttpStatus());
		$this->assertSame(415, $exception->getCode());
		$this->assertSame(409, OfficeOpenRefusedException::UNAVAILABLE);
		$this->assertSame(403, OfficeOpenRefusedException::NOT_PERMITTED);
	}//end testAnOfficeOpenRefusalIsItsStatus()

	/**
	 * A closed record names when, by whom and why, in the sentence and the
	 * body, and maps to a 409 where other note refusals map to a 400.
	 *
	 * @return void
	 */
	public function testAClosedRecordNamesWhenWhoAndWhy(): void {
		$closure   = ['at' => '2026-12-01T09:00:00Z', 'by' => 'anneli', 'reason' => 'case closed'];
		$exception = new EntriesClosedException($closure);

		$this->assertInstanceOf(NoteWriteRefusedException::class, $exception);
		$this->assertSame('This record is closed to new entries since 2026-12-01T09:00:00Z by anneli: case closed', $exception->getMessage());
		$this->assertSame(
			['error' => $exception->getMessage(), 'state' => 'closed', 'by' => 'anneli', 'at' => '2026-12-01T09:00:00Z', 'reason' => 'case closed'],
			$exception->toResponseBody()
		);
		$this->assertSame(409, EntriesClosedException::HTTP_STATUS);
		$this->assertSame(400, NoteWriteRefusedException::HTTP_STATUS);
	}//end testAClosedRecordNamesWhenWhoAndWhy()
}//end class
