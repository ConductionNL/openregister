<?php

/**
 * Nine exceptions that carry a value the caller acts on next to their
 * message: a withheld count, unconfirmed columns, a file id, a reason, a
 * surface, an error class, a verdict with routes, a status and a user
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

use OCA\OpenRegister\Exception\NoVtodoCalendarException;
use OCA\OpenRegister\Exception\RedactionNotPublishableException;
use OCA\OpenRegister\Middleware\AddressNotAllowedException;
use OCA\OpenRegister\Middleware\PrincipalBarredException;
use OCA\OpenRegister\Service\Dbal\QueryPreviewException;
use OCA\OpenRegister\Service\File\PublishedFileChangedException;
use OCA\OpenRegister\Service\Import\RecordImport\UnconfirmedMappingException;
use OCA\OpenRegister\Service\Survey\SurveyAnswerRefusedException;
use OCA\OpenRegister\Service\Survey\SurveyResultsWithheldException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each exception's carried value and message, tested on the exception
 * itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class CarriedValueExceptionsTest extends TestCase {

	/**
	 * Withheld survey results keep the answer count and read the reason as
	 * their message.
	 *
	 * @return void
	 */
	public function testWithheldSurveyResultsKeepTheCount(): void {
		$refusal = new SurveyResultsWithheldException(3, 'Fewer than 5 answers, so the results stay hidden.');

		$this->assertSame(3, $refusal->count);
		$this->assertSame('Fewer than 5 answers, so the results stay hidden.', $refusal->getMessage());
	}//end testWithheldSurveyResultsKeepTheCount()

	/**
	 * A refused survey answer keeps its status, and the two statuses it is
	 * built with are gone (410) and incomplete (400).
	 *
	 * @return void
	 */
	public function testARefusedSurveyAnswerKeepsItsStatus(): void {
		$refusal = new SurveyAnswerRefusedException('This survey is closed.', SurveyAnswerRefusedException::GONE);

		$this->assertSame(410, SurveyAnswerRefusedException::GONE);
		$this->assertSame(400, SurveyAnswerRefusedException::INCOMPLETE);
		$this->assertSame(410, $refusal->status);
		$this->assertSame('This survey is closed.', $refusal->getMessage());
	}//end testARefusedSurveyAnswerKeepsItsStatus()

	/**
	 * An unconfirmed mapping keeps the columns still to confirm, in order.
	 *
	 * @return void
	 */
	public function testAnUnconfirmedMappingKeepsItsColumns(): void {
		$refusal = new UnconfirmedMappingException('Confirm the mapping first.', ['naam', 'adres']);

		$this->assertInstanceOf(\InvalidArgumentException::class, $refusal);
		$this->assertSame(['naam', 'adres'], $refusal->columns);
		$this->assertSame('Confirm the mapping first.', $refusal->getMessage());
	}//end testAnUnconfirmedMappingKeepsItsColumns()

	/**
	 * A changed published file keeps its id and names it in the message.
	 *
	 * @return void
	 */
	public function testAChangedPublishedFileNamesItsId(): void {
		$refusal = new PublishedFileChangedException(42);

		$this->assertSame(42, $refusal->fileId);
		$this->assertSame('Published file 42 changed after it was published and is not served.', $refusal->getMessage());
	}//end testAChangedPublishedFileNamesItsId()

	/**
	 * A barred principal keeps the reason for the log while the message a
	 * person reads does not repeat it.
	 *
	 * @return void
	 */
	public function testABarredPrincipalKeepsTheReasonOutOfTheMessage(): void {
		$refusal = new PrincipalBarredException('erasure completed');

		$this->assertSame('erasure completed', $refusal->reason);
		$this->assertSame('Your account is barred from further interaction.', $refusal->getMessage());
		$this->assertStringNotContainsString('erasure', $refusal->getMessage());
	}//end testABarredPrincipalKeepsTheReasonOutOfTheMessage()

	/**
	 * A refused address keeps the surface it was refused on and answers a
	 * bare "Access forbidden".
	 *
	 * @return void
	 */
	public function testARefusedAddressKeepsItsSurface(): void {
		$refusal = new AddressNotAllowedException('api');

		$this->assertSame('api', $refusal->surface);
		$this->assertSame('Access forbidden', $refusal->getMessage());
	}//end testARefusedAddressKeepsItsSurface()

	/**
	 * A refused query preview names the database's error class in the
	 * message and keeps the cause chained.
	 *
	 * @return void
	 */
	public function testARefusedQueryPreviewNamesTheErrorClass(): void {
		$cause   = new RuntimeException('SQLSTATE[42P01]');
		$refusal = new QueryPreviewException('42P01', $cause);

		$this->assertSame('42P01', $refusal->errorClass);
		$this->assertSame('The database refused the query (42P01).', $refusal->getMessage());
		$this->assertSame($cause, $refusal->getPrevious());
	}//end testARefusedQueryPreviewNamesTheErrorClass()

	/**
	 * A redaction that cannot be published keeps the verdict and the routes
	 * a person can take next.
	 *
	 * @return void
	 */
	public function testAnUnpublishableRedactionKeepsVerdictAndRoutes(): void {
		$routes  = [['action' => 'review', 'label' => 'Review the regions']];
		$refusal = new RedactionNotPublishableException('Not every region was burnt in.', 'unverified', $routes);

		$this->assertSame('unverified', $refusal->verdict);
		$this->assertSame($routes, $refusal->routes);
		$this->assertSame('Not every region was burnt in.', $refusal->getMessage());
	}//end testAnUnpublishableRedactionKeepsVerdictAndRoutes()

	/**
	 * A missing task calendar names the user, and passes code and cause on.
	 *
	 * @return void
	 */
	public function testAMissingTaskCalendarNamesTheUser(): void {
		$cause   = new RuntimeException('CalDAV down');
		$refusal = new NoVtodoCalendarException('annemarie', 7, $cause);

		$this->assertSame('No VTODO-supporting calendar found for user annemarie', $refusal->getMessage());
		$this->assertSame(7, $refusal->getCode());
		$this->assertSame($cause, $refusal->getPrevious());
		$this->assertSame(0, (new NoVtodoCalendarException('annemarie'))->getCode());
	}//end testAMissingTaskCalendarNamesTheUser()
}//end class
