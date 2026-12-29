<?php

/**
 * Unit tests for saving a decided outcome on a DSAR case.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dsar-case-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DsarCaseOutcomeRecorder;
use OCA\OpenRegister\Controller\Support\DsarCaseResponses;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Saves a decided outcome on a case and answers with it, or with why it could not be saved.
 */
final class DsarCaseOutcomeRecorderTest extends TestCase {

	/**
	 * A saved outcome is answered with its payload and the case is saved with the recorded data.
	 *
	 * @return void
	 */
	public function testASavedOutcomeIsAnsweredWithItsPayload(): void {
		$case = new ObjectEntity();
		$accessor = $this->createMock(CaseObjectAccessorInterface::class);
		$accessor->expects($this->once())->method('save')->with($case, ['identityVerification' => ['status' => 'verified']]);
		$recorder = new DsarCaseOutcomeRecorder(accessor: $accessor, responses: new DsarCaseResponses());

		$response = $recorder->record(
			case: $case,
			data: ['identityVerification' => ['status' => 'verified']],
			status: 'verified',
			payload: ['status' => 'verified']
		);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['status' => 'verified'], $response->getData());
	}//end testASavedOutcomeIsAnsweredWithItsPayload()

	/**
	 * A failed save is a 400 that names the reason and keeps the decided status.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsAnsweredWithTheReasonAndTheDecidedStatus(): void {
		$accessor = $this->createMock(CaseObjectAccessorInterface::class);
		$accessor->method('save')->willThrowException(new RuntimeException('case is locked'));
		$recorder = new DsarCaseOutcomeRecorder(accessor: $accessor, responses: new DsarCaseResponses());

		$response = $recorder->record(case: new ObjectEntity(), data: [], status: 'refused', payload: ['status' => 'refused']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'case is locked', 'status' => 'refused'], $response->getData());
	}//end testAFailedSaveIsAnsweredWithTheReasonAndTheDecidedStatus()
}//end class
