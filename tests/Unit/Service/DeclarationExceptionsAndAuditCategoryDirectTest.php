<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use OCA\OpenRegister\Service\BulkJob\ReversibilityDeclarationException;
use OCA\OpenRegister\Service\Calculation\CalculationDeclarationException;
use OCA\OpenRegister\Service\Consent\ConsentDeclarationException;
use OCA\OpenRegister\Service\Decision\ReviewDeclarationException;
use OCA\OpenRegister\Service\Rules\DependentValueDeclarationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The schema-declaration refusals whose messages no test built, and AuditCategory::forAction.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\BulkJob\ReversibilityDeclarationException::class)]
#[CoversClass(\OCA\OpenRegister\Service\Calculation\CalculationDeclarationException::class)]
#[CoversClass(\OCA\OpenRegister\Service\Consent\ConsentDeclarationException::class)]
#[CoversClass(\OCA\OpenRegister\Service\Decision\ReviewDeclarationException::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rules\DependentValueDeclarationException::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
class DeclarationExceptionsAndAuditCategoryDirectTest extends TestCase {

	private const CODED = [
		['code' => 'E1', 'message' => 'field missing', 'path' => '/a'],
		['code' => 'E2', 'message' => 'bad operator', 'path' => '/b'],
	];

	public function testCodedRefusalsListEveryErrorWithItsCode(): void {
		$calculation = new CalculationDeclarationException(self::CODED);
		$consent     = new ConsentDeclarationException(self::CODED);
		$dependent   = new DependentValueDeclarationException(self::CODED);

		$this->assertSame('Invalid calculation declaration: [E1] field missing [E2] bad operator', $calculation->getMessage());
		$this->assertSame('Invalid x-openregister-consent declaration: [E1] field missing [E2] bad operator', $consent->getMessage());
		$this->assertSame('Invalid dependent value table: [E1] field missing [E2] bad operator', $dependent->getMessage());
		$this->assertSame(self::CODED, $calculation->getErrors());
		$this->assertSame(self::CODED, $consent->getErrors());
		$this->assertSame(self::CODED, $dependent->getErrors());
	}//end testCodedRefusalsListEveryErrorWithItsCode()

	public function testMessageOnlyRefusalsJoinTheMessagesAndTolerateAMissingOne(): void {
		$errors = [['message' => 'no undo for delete'], ['path' => '/x'], ['message' => 'unknown reviewer']];

		$reversibility = new ReversibilityDeclarationException($errors);
		$review        = new ReviewDeclarationException($errors);

		$this->assertSame('Invalid reversibility declaration: no undo for delete  unknown reviewer', $reversibility->getMessage());
		$this->assertSame('Invalid review declaration: no undo for delete  unknown reviewer', $review->getMessage());
		$this->assertSame($errors, $reversibility->getErrors());
		$this->assertSame($errors, $review->getErrors());
	}//end testMessageOnlyRefusalsJoinTheMessagesAndTolerateAMissingOne()

	public function testConfigurationActionsAreAdministrative(): void {
		foreach (['schema.updated', 'register.created', 'organisation.member.added', 'settings.changed'] as $action) {
			$this->assertSame(AuditCategory::ADMINISTRATIVE, AuditCategory::forAction($action), $action);
		}
	}//end testConfigurationActionsAreAdministrative()

	public function testEverythingElseIsDomain(): void {
		foreach (['create', 'update', 'schemas.updated', 'object.schema.updated', '', null] as $action) {
			$this->assertSame(AuditCategory::DOMAIN, AuditCategory::forAction($action), var_export($action, true));
		}
	}//end testEverythingElseIsDomain()
}//end class
