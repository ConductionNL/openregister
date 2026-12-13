<?php

/**
 * Eight refusals that name what they refused: a cascade restore, missing app
 * configuration, an undeclared feature toggle, unacknowledged link conflicts,
 * a missing task mandate, a bulk job, a task form and an office sanitisation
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

use OCA\OpenRegister\AppHost\Exception\ConfigurationMissingException;
use OCA\OpenRegister\AppHost\Exception\FeatureToggleRefusedException;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Exception\TaskFormRefusedException;
use OCA\OpenRegister\Exception\TaskMandateRefusedException;
use OCA\OpenRegister\Service\Archival\LinkConflictsNotAcknowledgedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreItem;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject;
use OCA\OpenRegister\Service\Deletion\CascadeRestorePlan;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each refusal's sentence, status and named parts, tested on the exception
 * itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class NamedRefusalsTest extends TestCase {

	/**
	 * A forbidden cascade restore is a 403 counting the forbidden objects
	 * per schema; objects of other classes do not count.
	 *
	 * @return void
	 */
	public function testAForbiddenCascadeRestoreCountsPerSchema(): void {
		$plan = new CascadeRestorePlan(
			'root-uuid',
			true,
			[
				new CascadeRestoreItem(CascadeRestoreService::CLASS_FORBIDDEN, 'no update right', new CascadeRestoreSubject('a', 'zaak')),
				new CascadeRestoreItem(CascadeRestoreService::CLASS_FORBIDDEN, 'no update right', new CascadeRestoreSubject('b', 'document')),
				new CascadeRestoreItem(CascadeRestoreService::CLASS_FORBIDDEN, 'no update right', new CascadeRestoreSubject('c', 'zaak')),
				new CascadeRestoreItem('changed', 'changed since', new CascadeRestoreSubject('d', 'zaak')),
			]
		);

		$refusal = CascadeRestoreRefusedException::forbidden($plan);

		$this->assertSame(403, $refusal->status);
		$this->assertSame('You may not restore 3 related object(s) in schema(s) zaak, document; nothing was restored', $refusal->getMessage());
		$this->assertSame(['forbidden' => ['count' => 3, 'schemas' => ['zaak' => 2, 'document' => 1]]], $refusal->details);
	}//end testAForbiddenCascadeRestoreCountsPerSchema()

	/**
	 * A cascade over the cap is a 409 naming the cap.
	 *
	 * @return void
	 */
	public function testACascadeOverTheCapIsAConflict(): void {
		$refusal = CascadeRestoreRefusedException::tooLarge(500);

		$this->assertSame(409, $refusal->status);
		$this->assertSame('The delete cascaded to more than 500 objects; restore them in parts or with cascade: false', $refusal->getMessage());
		$this->assertSame(['cap' => 500], $refusal->details);
	}//end testACascadeOverTheCapIsAConflict()

	/**
	 * Missing configuration is a 503 naming the app and key; an undeclared
	 * toggle is a 422 naming the app and toggle.
	 *
	 * @return void
	 */
	public function testAppHostRefusalsNameTheAppAndKey(): void {
		$previous = new RuntimeException('not found');
		$missing  = new ConfigurationMissingException('dossiq', 'case_register', $previous);

		$this->assertSame(503, $missing->getCode());
		$this->assertSame('dossiq', $missing->getAppId());
		$this->assertSame('case_register', $missing->getConfigKey());
		$this->assertSame($previous, $missing->getPrevious());
		$this->assertSame(
			'[AppHost:dossiq] configuration "case_register" is not set. Run the app setup or POST /api/settings/load to initialise registers and schemas.',
			$missing->getMessage()
		);

		$toggle = new FeatureToggleRefusedException('dossiq', 'beta-inbox');

		$this->assertSame(422, $toggle->getCode());
		$this->assertSame('dossiq', $toggle->getAppId());
		$this->assertSame('beta-inbox', $toggle->getKey());
		$this->assertSame('[AppHost:dossiq] feature toggle "beta-inbox" is not declared by this app, so it cannot be set.', $toggle->getMessage());
	}//end testAppHostRefusalsNameTheAppAndKey()

	/**
	 * Unacknowledged link conflicts keep the conflicts and whether the list
	 * was cut, in one fixed sentence.
	 *
	 * @return void
	 */
	public function testUnacknowledgedConflictsKeepTheListAndItsCut(): void {
		$conflicts = [['uuid' => 'x', 'schema' => 'zaak']];
		$refusal   = new LinkConflictsNotAcknowledgedException($conflicts, true);

		$this->assertSame($conflicts, $refusal->getConflicts());
		$this->assertTrue($refusal->isTruncated());
		$this->assertFalse((new LinkConflictsNotAcknowledgedException([], false))->isTruncated());
		$this->assertSame('This record has link conflicts; destroying it needs acknowledgeConflicts: true and a reason', $refusal->getMessage());
	}//end testUnacknowledgedConflictsKeepTheListAndItsCut()

	/**
	 * A missing mandate names the user and the verb, in that order.
	 *
	 * @return void
	 */
	public function testAMissingMandateNamesUserAndVerb(): void {
		$refusal = new TaskMandateRefusedException('approve', 'ines');

		$this->assertSame("'ines' does not hold the mandate 'approve' this task requires.", $refusal->getMessage());
		$this->assertSame('approve', $refusal->getVerb());
		$this->assertSame('ines', $refusal->getUid());
	}//end testAMissingMandateNamesUserAndVerb()

	/**
	 * A bulk-job refusal reads as `refused` with no details unless given.
	 *
	 * @return void
	 */
	public function testABulkJobRefusalDefaultsToRefused(): void {
		$plain = new BulkJobRefusedException('Not allowed.');

		$this->assertSame('refused', $plain->getReason());
		$this->assertSame([], $plain->getDetails());

		$named = new BulkJobRefusedException('Too many rows.', 'too-large', ['max' => 10000]);

		$this->assertSame('too-large', $named->getReason());
		$this->assertSame(['max' => 10000], $named->getDetails());
	}//end testABulkJobRefusalDefaultsToRefused()

	/**
	 * A task-form refusal keeps its kind and the fields it names.
	 *
	 * @return void
	 */
	public function testATaskFormRefusalKeepsKindAndFields(): void {
		$refusal = new TaskFormRefusedException('Fill in every required field.', TaskFormRefusedException::KIND_MISSING, ['besluit', 'toelichting']);

		$this->assertSame('missing', $refusal->getKind());
		$this->assertSame(['besluit', 'toelichting'], $refusal->getFields());
		$this->assertSame('Fill in every required field.', $refusal->getMessage());
		$this->assertSame([], (new TaskFormRefusedException('No subject.', TaskFormRefusedException::KIND_NO_SUBJECT))->getFields());
	}//end testATaskFormRefusalKeepsKindAndFields()

	/**
	 * A sanitisation failure without a message reads as its reason; a
	 * message wins.
	 *
	 * @return void
	 */
	public function testASanitisationFailureDefaultsToItsReason(): void {
		$plain = new SanitizationException(SanitizationException::REASON_ENCRYPTED);

		$this->assertSame('Office document sanitisation failed: encrypted', $plain->getMessage());
		$this->assertSame('encrypted', $plain->getReason());
		$this->assertSame('encrypted', $plain->reason);

		$described = new SanitizationException(SanitizationException::REASON_CORRUPT_ZIP, 'The .docx is not a valid zip.');

		$this->assertSame('The .docx is not a valid zip.', $described->getMessage());
		$this->assertSame('corrupt-zip', $described->getReason());
	}//end testASanitisationFailureDefaultsToItsReason()
}//end class
