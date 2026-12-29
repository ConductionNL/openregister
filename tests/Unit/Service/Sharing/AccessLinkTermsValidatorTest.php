<?php

/**
 * AccessLinkTermsValidator: the refusals of a mint, one by one.
 *
 * Each check answers on its own: the subject kind and id, the declared
 * capabilities, the draft preview rule, the journey an edit link carries and
 * the expiry. No store, no secret: the validator is pure.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use InvalidArgumentException;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Service\Sharing\AccessLinkTermsValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessLinkTermsValidator::class)]
class AccessLinkTermsValidatorTest extends TestCase {

	private AccessLinkTermsValidator $validator;

	protected function setUp(): void {
		$this->validator = new AccessLinkTermsValidator();
	}

	public function testSubjectTypeIsTrimmedAndLowercased(): void {
		$this->assertSame('object', $this->validator->requireSubjectType(subjectType: '  Object '));
		$this->assertSame(AccessLink::SUBJECT_OBJECT_DRAFT, $this->validator->requireSubjectType(subjectType: AccessLink::SUBJECT_OBJECT_DRAFT));
	}

	public function testUnknownSubjectTypeNamesTheKnownOnes(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("'folder' is not a link subject: use object, view, file.");
		$this->validator->requireSubjectType(subjectType: 'folder');
	}

	public function testBlankSubjectIdIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->validator->requireSubjectId(subjectId: '   ');
	}

	public function testSubjectIdIsTrimmed(): void {
		$this->assertSame('abc', $this->validator->requireSubjectId(subjectId: ' abc '));
	}

	public function testCapabilitiesAlwaysStartWithReadAndDropDuplicatesAndBlanks(): void {
		$declared = $this->validator->normaliseCapabilities(capabilities: [' Comment ', 'read', '', 'comment']);
		$this->assertSame([AccessLink::CAP_READ, AccessLink::CAP_COMMENT], $declared);
	}

	public function testNonStringCapabilityIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A capability must be named as a string.');
		$this->validator->normaliseCapabilities(capabilities: [3]);
	}

	public function testUnknownCapabilityIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("'delete' is not a link capability");
		$this->validator->normaliseCapabilities(capabilities: ['delete']);
	}

	public function testDraftPreviewMayOnlyRead(): void {
		$this->validator->requireReadOnlyPreview(subjectType: AccessLink::SUBJECT_OBJECT_DRAFT, capabilities: [AccessLink::CAP_READ]);
		$this->validator->requireReadOnlyPreview(subjectType: AccessLink::SUBJECT_OBJECT, capabilities: [AccessLink::CAP_READ, AccessLink::CAP_EDIT]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A draft preview link can only read.');
		$more = [AccessLink::CAP_READ, AccessLink::CAP_COMMENT];
		$this->validator->requireReadOnlyPreview(subjectType: AccessLink::SUBJECT_OBJECT_DRAFT, capabilities: $more);
	}

	public function testEditJourneyNeedsAnObjectAndAName(): void {
		$this->assertSame('intake', $this->validator->requireObjectJourney(subjectType: AccessLink::SUBJECT_OBJECT, journey: 'intake'));

		try {
			$this->validator->requireObjectJourney(subjectType: AccessLink::SUBJECT_VIEW, journey: 'intake');
			$this->fail('A view link cannot declare edit.');
		} catch (InvalidArgumentException $refusal) {
			$this->assertSame('Only a link over one object can declare edit.', $refusal->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('must name the journey');
		$this->validator->requireObjectJourney(subjectType: AccessLink::SUBJECT_OBJECT, journey: null);
	}

	public function testMissingExpiryIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('must carry an expiry');
		$this->validator->requireExpiry(expiresAt: null);
	}

	public function testPastExpiryIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('must expire in the future');
		$this->validator->requireExpiry(expiresAt: '2001-01-01T00:00:00+00:00');
	}

	public function testUnreadableExpiryNamesTheValue(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("'not a date' is not a date this instance can read");
		$this->validator->requireExpiry(expiresAt: 'not a date');
	}

	public function testFutureExpiryIsReturnedAsDate(): void {
		$expiry = $this->validator->requireExpiry(expiresAt: '2999-01-01T00:00:00+00:00');
		$this->assertSame('2999', $expiry->format('Y'));
	}
}
