<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DsarCaseResponses;
use OCA\OpenRegister\Service\Gdpr\Export\SignedBundle;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

/**
 * The error and download responses of the case API keep their status and body.
 */
final class DsarCaseResponsesTest extends TestCase {
	public function testBadRequestCarriesTheReason(): void {
		$response = (new DsarCaseResponses())->badRequest(message: 'nope');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'nope'], $response->getData());
	}

	public function testUnsavedOutcomeCarriesReasonAndStatus(): void {
		$response = (new DsarCaseResponses())->unsavedOutcome(message: 'save failed', status: 'verified');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'save failed', 'status' => 'verified'], $response->getData());
	}

	public function testNotFoundOrDeniedIsA404(): void {
		$response = (new DsarCaseResponses())->notFoundOrDenied();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Not found or not authorised.'], $response->getData());
	}

	public function testBundleDownloadWithoutABundleIsA403(): void {
		$response = (new DsarCaseResponses())->bundleDownload(id: 'c1', bundle: null);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testBundleDownloadServesThePdf(): void {
		$bundle = new SignedBundle(bytes: '%PDF-x', contentHash: 'h', signed: true, signatureState: 'signed');

		$response = (new DsarCaseResponses())->bundleDownload(id: 'c1', bundle: $bundle);

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('%PDF-x', $response->render());
		$this->assertStringContainsString('dsar-case-c1.pdf', (string)$response->getHeaders()['Content-Disposition']);
	}
}
