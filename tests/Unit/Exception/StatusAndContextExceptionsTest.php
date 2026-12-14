<?php

/**
 * Nine exceptions that answer a status or name their context: an office
 * server requirement, object file access, a blocked duplicate, a running
 * identifier migration, a resolver property, a write rule, the foundation,
 * a code run and a refused repair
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

use OCA\OpenRegister\AppHost\Exception\FoundationUnavailableException;
use OCA\OpenRegister\Db\IdentifierSchemeRun;
use OCA\OpenRegister\Exception\DuplicateBlockedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ObjectFileAccessDeniedException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Exception\RepairRefusedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use OCA\OpenRegister\Service\Flow\CodeRunFailedException;
use OCA\OpenRegister\Service\IdentifierSchemeMigrationRunningException;
use OCA\OpenRegister\Service\Resolver\Exception\PropertyNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey;
use PHPUnit\Framework\TestCase;

/**
 * Each exception's status and named context, tested on the exception itself
 * rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class StatusAndContextExceptionsTest extends TestCase {

	/**
	 * The office server requirement answers its error code and fixed
	 * sentence, and maps to a 501.
	 *
	 * @return void
	 */
	public function testAnOfficeServerRequirementAnswersItsCode(): void {
		$exception = new OfficeServerRequiredException();

		$this->assertSame(OfficeServerRequiredException::MESSAGE, $exception->getMessage());
		$this->assertSame(['error' => 'office_server_required', 'message' => OfficeServerRequiredException::MESSAGE], $exception->toResponseData());
		$this->assertSame(501, OfficeServerRequiredException::HTTP_STATUS);
	}//end testAnOfficeServerRequirementAnswersItsCode()

	/**
	 * An object the caller may not read is "not found" (404, nothing
	 * disclosed); one it may read but not change is a 403 saying so.
	 *
	 * @return void
	 */
	public function testAnUnreadableObjectReadsAsNotFound(): void {
		$hidden = new ObjectFileAccessDeniedException(ObjectFileAccessDeniedException::NOT_READABLE);
		$locked = new ObjectFileAccessDeniedException(ObjectFileAccessDeniedException::NOT_CHANGEABLE);

		$this->assertInstanceOf(NotAuthorizedException::class, $hidden);
		$this->assertSame('Object not found', $hidden->getMessage());
		$this->assertSame(404, $hidden->getHttpStatus());
		$this->assertSame(404, $hidden->getCode());
		$this->assertSame('You may not change the files of this object', $locked->getMessage());
		$this->assertSame(403, $locked->getHttpStatus());
	}//end testAnUnreadableObjectReadsAsNotFound()

	/**
	 * A blocked duplicate is a 409 with its matches, none by default.
	 *
	 * @return void
	 */
	public function testABlockedDuplicateIsAConflictWithItsMatches(): void {
		$plain = new DuplicateBlockedException();

		$this->assertSame(409, $plain->getCode());
		$this->assertSame('This object duplicates one that already exists.', $plain->getMessage());
		$this->assertSame([], $plain->getMatches());
		$this->assertSame([['uuid' => 'a', 'score' => 0.97]], (new DuplicateBlockedException('Duplicate.', [['uuid' => 'a', 'score' => 0.97]]))->getMatches());
	}//end testABlockedDuplicateIsAConflictWithItsMatches()

	/**
	 * A running migration names the sequence, and the run when known, its
	 * starter or "the system".
	 *
	 * @return void
	 */
	public function testARunningMigrationNamesTheRunWhenKnown(): void {
		$this->assertSame(
			'Sequence "zaaknummer" is already being migrated; wait until that migration has finished.',
			(new IdentifierSchemeMigrationRunningException('zaaknummer'))->getMessage()
		);

		$run = new IdentifierSchemeRun();
		$run->setId(7);
		$run->setSchemaId(12);
		$run->setProperty('nummer');

		$bySystem = new IdentifierSchemeMigrationRunningException('zaaknummer', $run);

		$this->assertSame(
			'Sequence "zaaknummer" is already being migrated (run 7 on schema 12, property "nummer", started by the system); wait until that migration has finished.',
			$bySystem->getMessage()
		);
		$this->assertSame($run, $bySystem->getRunning());

		$run->setStartedBy('ines');

		$this->assertStringContainsString('started by ines)', (new IdentifierSchemeMigrationRunningException('zaaknummer', $run))->getMessage());
	}//end testARunningMigrationNamesTheRunWhenKnown()

	/**
	 * A missing resolver property names the value, the config key, the app
	 * and the schema.
	 *
	 * @return void
	 */
	public function testAMissingResolverPropertyNamesWhereItCameFrom(): void {
		$exception = new PropertyNotFoundException(new ResolverConfigKey('dossiq', 'status_property'), 'zaakstatus', 'zaak');

		$this->assertSame('Property "zaakstatus" (from config key "status_property" on app "dossiq") not found on schema "zaak".', $exception->getMessage());
		$this->assertSame('zaak', $exception->getSchemaIdentifier());
		$this->assertSame('zaakstatus', $exception->getResolvedValue());
	}//end testAMissingResolverPropertyNamesWhereItCameFrom()

	/**
	 * A refused write rule is a validation error carrying its violations.
	 *
	 * @return void
	 */
	public function testARefusedWriteRuleCarriesItsViolations(): void {
		$violations = [['property' => 'bsn', 'rule' => WriteRuleRefusedException::RULE_IMMUTABLE]];
		$exception  = new WriteRuleRefusedException('bsn cannot change once set.', $violations);

		$this->assertInstanceOf(ValidationException::class, $exception);
		$this->assertSame($violations, $exception->getViolations());
		$this->assertSame('bsn cannot change once set.', $exception->getMessage());
	}//end testARefusedWriteRuleCarriesItsViolations()

	/**
	 * An unavailable foundation is a 503 naming the app, with a default
	 * detail.
	 *
	 * @return void
	 */
	public function testAnUnavailableFoundationIsA503NamingTheApp(): void {
		$exception = new FoundationUnavailableException('dossiq');

		$this->assertSame(503, $exception->getCode());
		$this->assertSame('dossiq', $exception->getAppId());
		$this->assertSame('[AppHost:dossiq] OpenRegister foundation unavailable: OpenRegister is not installed or enabled.', $exception->getMessage());
		$this->assertSame('[AppHost:dossiq] OpenRegister foundation unavailable: schema missing', (new FoundationUnavailableException('dossiq', 'schema missing'))->getMessage());
	}//end testAnUnavailableFoundationIsA503NamingTheApp()

	/**
	 * A failed code run keeps its log lines as a re-indexed list of strings,
	 * none when built plainly.
	 *
	 * @return void
	 */
	public function testAFailedCodeRunKeepsItsLogsAsText(): void {
		$failure = CodeRunFailedException::withLogs('The step timed out.', ['a' => 'start', 'b' => 42]);

		$this->assertSame('The step timed out.', $failure->getMessage());
		$this->assertSame(['start', '42'], $failure->getLogs());
		$this->assertSame([], (new CodeRunFailedException('plain'))->getLogs());
		$this->assertSame([], CodeRunFailedException::withLogs('none')->getLogs());
	}//end testAFailedCodeRunKeepsItsLogsAsText()

	/**
	 * A refused repair keeps its reason apart from its sentence.
	 *
	 * @return void
	 */
	public function testARefusedRepairKeepsItsReason(): void {
		$exception = new RepairRefusedException('Run the dry run first.', 'no-dry-run');

		$this->assertSame('Run the dry run first.', $exception->getMessage());
		$this->assertSame('no-dry-run', $exception->getReason());
		$this->assertNull($exception->getPrevious());
	}//end testARefusedRepairKeepsItsReason()
}//end class
