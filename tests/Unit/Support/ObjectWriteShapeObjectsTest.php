<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: ObjectSlugScope (suffix flag,
 * description and log context with or without a register),
 * RelationPropertyShape (target schema id from `$ref` or `items.$ref`,
 * numeric only; relation detection), ComputedExpression::templateName,
 * WriteConstraintCheck (read-only and immutable violations, strict
 * comparison, absent incoming keys are no change), IntegrityAuditEntry's
 * fluent setters and RelationLookup's copies.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\IntegrityAuditEntry;
use OCA\OpenRegister\Service\Object\RelationLookup;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedExpression;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugScope;
use OCA\OpenRegister\Service\Object\SaveObject\RelationPropertyShape;
use OCA\OpenRegister\Service\Object\WriteConstraintCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugScope::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationPropertyShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedExpression::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\WriteConstraintCheck::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\IntegrityAuditEntry::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\RelationLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
final class ObjectWriteShapeObjectsTest extends TestCase {

	private const READ_ONLY = "Property '%s' is declared readOnly and cannot be modified after creation.";

	private function schema(?array $configuration): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('zaak');
		$schema->setConfiguration($configuration);
		return $schema;
	}

	public function testTheSlugSuffixIsOnOnlyWhenTrue(): void {
		$this->assertTrue((new ObjectSlugScope(null, $this->schema(['objectSlugSuffix' => true])))->suffixOn());
		$this->assertFalse((new ObjectSlugScope(null, $this->schema(['objectSlugSuffix' => 'true'])))->suffixOn());
		$this->assertFalse((new ObjectSlugScope(null, $this->schema(null)))->suffixOn());
	}

	public function testASlugScopeDescribesItself(): void {
		$register = new Register();
		$register->setId(3);
		$register->setSlug('zaken');
		$scope = new ObjectSlugScope($register, $this->schema([]));

		$this->assertSame('register zaken (3) / schema zaak (7)', $scope->describe());
		$this->assertSame(
			['app' => 'openregister', 'path' => 'x.php', 'registerId' => 3, 'registerSlug' => 'zaken', 'schemaId' => 7, 'schemaSlug' => 'zaak'],
			$scope->context('x.php')
		);

		$bare = new ObjectSlugScope(null, $this->schema([]));
		$this->assertSame('register  () / schema zaak (7)', $bare->describe());
		$this->assertNull($bare->context('x')['registerId']);
		$this->assertNull($bare->context('x')['registerSlug']);
	}

	public function testATargetSchemaIdIsAPositiveNumber(): void {
		$this->assertSame(5, (new RelationPropertyShape(['$ref' => 5]))->targetSchemaId());
		$this->assertSame(5, (new RelationPropertyShape(['$ref' => '5']))->targetSchemaId());
		$this->assertSame(9, (new RelationPropertyShape(['type' => 'array', 'items' => ['$ref' => '9']]))->targetSchemaId());
		$this->assertSame(5, (new RelationPropertyShape(['$ref' => '5', 'items' => ['$ref' => '9']]))->targetSchemaId());
		$this->assertNull((new RelationPropertyShape(['$ref' => '#/components/schemas/zaak']))->targetSchemaId());
		$this->assertNull((new RelationPropertyShape(['$ref' => 0]))->targetSchemaId());
		$this->assertNull((new RelationPropertyShape(['$ref' => '-3']))->targetSchemaId());
		$this->assertNull((new RelationPropertyShape(['$ref' => '5abc']))->targetSchemaId());
		$this->assertNull((new RelationPropertyShape(['items' => 'x']))->targetSchemaId());
		$this->assertNull((new RelationPropertyShape([]))->targetSchemaId());
	}

	public function testRelationDetection(): void {
		$this->assertTrue((new RelationPropertyShape(['$ref' => 'zaak']))->isRelation());
		$this->assertTrue((new RelationPropertyShape(['type' => 'string', 'format' => 'uuid']))->isRelation());
		$this->assertTrue((new RelationPropertyShape(['type' => 'array', 'items' => ['format' => 'uuid']]))->isRelation());
		$this->assertTrue((new RelationPropertyShape(['type' => 'array', 'items' => ['$ref' => '4']]))->isRelation());
		$this->assertTrue((new RelationPropertyShape(['type' => 'object', 'items' => ['oneOf' => [['type' => 'string'], ['$ref' => '4']]]]))->isRelation());
		$this->assertFalse((new RelationPropertyShape(['type' => 'object', 'items' => ['oneOf' => [['type' => 'string']]]]))->isRelation());
		// A oneOf under items counts only for an object property.
		$this->assertFalse((new RelationPropertyShape(['type' => 'string', 'items' => ['oneOf' => [['$ref' => '4']]]]))->isRelation());
		$this->assertFalse((new RelationPropertyShape(['type' => 'array', 'items' => ['type' => 'string']]))->isRelation());
		$this->assertFalse((new RelationPropertyShape(['type' => 'string', '$ref' => '']))->isRelation());
		$this->assertNull((new RelationPropertyShape(['type' => 'string']))->uuidIn('5f2b6c1e-8d7a-4b3c-9e1f-0a2b3c4d5e6f'));
	}

	public function testAComputedTemplateNameHashesTheExpression(): void {
		$expression = new ComputedExpression(new Schema(), 'total', '{{ a + b }}');

		$this->assertSame('computed_total_'.hash('xxh128', '{{ a + b }}'), $expression->templateName());
		$this->assertNotSame($expression->templateName(), (new ComputedExpression(new Schema(), 'total', '{{ a - b }}'))->templateName());
	}

	public function testReadOnlyViolations(): void {
		$check = new WriteConstraintCheck(['code' => 'B', 'same' => 1, 'num' => '1'], ['code' => 'A', 'same' => 1, 'num' => 1, 'kept' => 'x']);

		$this->assertTrue($check->hasStored());
		$this->assertSame(
			[
				['property' => 'code', 'attempted' => 'B', 'stored' => 'A', 'message' => sprintf(self::READ_ONLY, 'code')],
				['property' => 'num', 'attempted' => '1', 'stored' => 1, 'message' => sprintf(self::READ_ONLY, 'num')],
			],
			$check->readOnlyViolations(['code', 'same', 'num', 'kept', 'absent'])
		);
		$this->assertFalse((new WriteConstraintCheck([], []))->hasStored());
	}

	public function testImmutableOnlyOnceSet(): void {
		$check = new WriteConstraintCheck(
			['code' => 'B', 'empty' => 'now', 'null' => 'now', 'zero' => 1],
			['code' => 'A', 'empty' => '', 'null' => null, 'zero' => 0]
		);

		$this->assertSame(
			[
				['property' => 'code', 'attempted' => 'B', 'stored' => 'A', 'message' => "Property 'code' is immutable once set and cannot be changed."],
				['property' => 'zero', 'attempted' => 1, 'stored' => 0, 'message' => "Property 'zero' is immutable once set and cannot be changed."],
			],
			$check->immutableViolations(['code', 'empty', 'null', 'zero', 'absent'])
		);
	}

	public function testAnIntegrityEntryIsFilledFluently(): void {
		$entry = new IntegrityAuditEntry('update', 'u-1', ['a'], 'jan');
		$object = new ObjectEntity();
		$until = new DateTimeImmutable('2030-01-01');

		$this->assertNull($entry->expiresNoEarlierThan);
		$this->assertSame($entry, $entry->within('7', '3')->about($object)->lastingUntil($until));
		$this->assertSame(['7', '3'], [$entry->schemaId, $entry->registerId]);
		$this->assertSame($object, $entry->object);
		$this->assertSame($until, $entry->expiresNoEarlierThan);
		$this->assertNull($entry->lastingUntil(null)->expiresNoEarlierThan);
	}

	public function testARelationLookupChangesOnlyItsCopies(): void {
		$lookup = new RelationLookup('u-1', ['_limit' => 5]);
		$this->assertSame(['relations', true, true], [$lookup->lists(), $lookup->appliesRbac(), $lookup->appliesMultitenancy()]);
		$this->assertSame([null, null, false], [$lookup->registerId(), $lookup->schemaId(), $lookup->isPinned()]);

		$open = $lookup->filteredBy(false, true);
		$this->assertFalse($open->appliesRbac());
		$this->assertTrue($open->appliesMultitenancy());
		$this->assertTrue($lookup->appliesRbac());
		$this->assertFalse($lookup->filteredBy(true, false)->appliesMultitenancy());

		$pinned = $open->pinnedTo(3, 7);
		$this->assertSame([3, 7, true], [$pinned->registerId(), $pinned->schemaId(), $pinned->isPinned()]);
		$this->assertFalse($open->isPinned());
		$this->assertFalse($lookup->pinnedTo(3, null)->isPinned());
		$this->assertFalse($lookup->pinnedTo(null, 7)->isPinned());

		$used = $pinned->listing('used');
		$this->assertSame('used', $used->lists());
		$this->assertSame('relations', $pinned->lists());
		$this->assertSame(['_limit' => 5], $used->query);
	}
}
