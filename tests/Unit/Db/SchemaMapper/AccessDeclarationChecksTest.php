<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of AccessDeclarationChecks: authorization.audit needs a
 * non-empty read rule (offenders named), absent annotations are skipped,
 * break-glass and relationship-grant blocks are refused with their key as
 * prefix, and an invalid confidentiality block is logged, not refused.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks;
use OCA\OpenRegister\Db\SchemaMapper\FailClosedDeclarationChecks;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks
 * @covers \OCA\OpenRegister\Db\SchemaMapper\FailClosedDeclarationChecks
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses \OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator
 * @uses \OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration
 * @uses \OCA\OpenRegister\Service\Rbac\RelationshipGrantDeclaration
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults
 * @uses \OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Rbac\HierarchyAnnotationValidator
 */
final class AccessDeclarationChecksTest extends TestCase {

	private function schema(array $properties = [], array $configuration = [], ?array $authorization = null): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setProperties($properties);
		$schema->setConfiguration($configuration);
		$schema->setAuthorization($authorization);
		return $schema;
	}//end schema()

	private function refusal(callable $call): ?string {
		try {
			$call();
		} catch (Exception $e) {
			return $e->getMessage();
		}

		return null;
	}//end refusal()

	public function testRevealAuditNeedsANonEmptyReadRule(): void {
		$checks = new AccessDeclarationChecks($this->createMock(LoggerInterface::class));
		$properties = [
			'bsn' => ['type' => 'string', 'authorization' => ['audit' => true]],
			'naam' => ['type' => 'string', 'authorization' => ['audit' => true, 'read' => ['group' => 'kcc']]],
			'iban' => ['type' => 'string', 'authorization' => ['audit' => true, 'read' => []]],
			'adres' => ['type' => 'string', 'authorization' => ['audit' => 'yes']],
			'mail' => ['type' => 'string', 'authorization' => ['audit' => true, 'read' => 'kcc']],
			'note' => ['type' => 'string', 'authorization' => 'open'],
			'plain' => 'string',
		];

		$this->assertSame(
			'authorization.audit is only meaningful on a property with a read rule, and these have none: bsn, iban, mail',
			$this->refusal(fn () => $checks->checkRevealAudit($this->schema($properties)))
		);
		$fine = $this->schema(['naam' => $properties['naam'], 'adres' => $properties['adres']]);
		$this->assertNull($this->refusal(fn () => $checks->checkRevealAudit($fine)));
		$this->assertNull($this->refusal(fn () => $checks->checkRevealAudit($this->schema())));
	}//end testRevealAuditNeedsANonEmptyReadRule()

	public function testAbsentAnnotationsAreSkipped(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method($this->anything());
		$checks = new AccessDeclarationChecks($logger);
		$schema = $this->schema(['title' => ['type' => 'string']], ['x-openregister-break-glass' => null], ['read' => ['group' => 'x']]);

		$all = ['checkDepartmentMatrix', 'checkHierarchy', 'checkClassification'];
		foreach ($all as $check) {
			$this->assertNull($this->refusal(fn () => $checks->$check($schema)), $check);
		}

		$failClosed = new FailClosedDeclarationChecks($logger);
		foreach (['checkBreakGlass', 'checkRelationshipGrants', 'checkConfidentiality'] as $check) {
			$this->assertNull($this->refusal(fn () => $failClosed->$check($schema)), $check);
		}

		$this->assertNull($this->refusal(fn () => $checks->checkDepartmentMatrix($this->schema(authorization: null))));
	}//end testAbsentAnnotationsAreSkipped()

	public function testAnUnknownHierarchyKeyIsLoggedAndTheHierarchyIsKept(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[OpenRegister.SchemaMapper] Ignored 1 unknown x-openregister-hierarchy key(s) on schema "zaak": Unknown key "property" was ignored.'
		);
		$schema = $this->schema(['up' => ['type' => 'string', '$ref' => 'uuid-1']], ['x-openregister-hierarchy' => ['parent' => 'up', 'property' => 'up']]);
		$schema->setUuid('uuid-1');

		$this->assertNull($this->refusal(fn () => (new AccessDeclarationChecks($logger))->checkHierarchy($schema)));
	}//end testAnUnknownHierarchyKeyIsLoggedAndTheHierarchyIsKept()

	public function testBreakGlassAndRelationshipGrantBlocksAreRefusedWithTheirKey(): void {
		$checks = new FailClosedDeclarationChecks($this->createMock(LoggerInterface::class));
		$this->assertSame(
			'x-openregister-break-glass: the declaration must be an object',
			$this->refusal(fn () => $checks->checkBreakGlass($this->schema(configuration: ['x-openregister-break-glass' => 'on'])))
		);
		$this->assertSame(
			'x-openregister-relationship-grants: the declaration must be an object',
			$this->refusal(fn () => $checks->checkRelationshipGrants($this->schema(configuration: ['x-openregister-relationship-grants' => 'on'])))
		);
	}//end testBreakGlassAndRelationshipGrantBlocksAreRefusedWithTheirKey()

	public function testAnInvalidConfidentialityBlockIsLoggedNotRefused(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[OpenRegister.SchemaMapper] x-openregister-confidentiality on schema "zaak" is invalid and fails closed'
			.' (objects with a tier are hidden until fixed): must be an object with tiers, tierProperty and clearance.'
		);
		$checks = new FailClosedDeclarationChecks($logger);

		$schema = $this->schema(configuration: ['x-openregister-confidentiality' => 'secret']);
		$this->assertNull($this->refusal(fn () => $checks->checkConfidentiality($schema)));
	}//end testAnInvalidConfidentialityBlockIsLoggedNotRefused()

	public function testAValidConfidentialityBlockIsNotLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method($this->anything());
		$block = ['tiers' => ['public', 'confidential'], 'tierProperty' => 'confidentialityTier', 'clearance' => ['confidential' => 'raadsleden']];
		$schema = $this->schema(['confidentialityTier' => ['type' => 'string']], ['x-openregister-confidentiality' => $block]);

		$this->assertNull($this->refusal(fn () => (new FailClosedDeclarationChecks($logger))->checkConfidentiality($schema)));
	}//end testAValidConfidentialityBlockIsNotLogged()
}//end class
