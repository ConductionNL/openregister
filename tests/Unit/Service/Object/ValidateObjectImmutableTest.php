<?php

/**
 * OpenRegister - `immutable: true` on a property.
 *
 * Pins the one behaviour that separates immutable from readOnly: the first
 * value is accepted.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationLookups;
use OCA\OpenRegister\Service\Object\ValidationSchemaSource;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Object\WriteConstraintCheck;

#[CoversClass(\OCA\OpenRegister\Service\Object\ValidateObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ValidationLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ValidationSchemaSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\WriteConstraintCheck::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ValidateObjectImmutableTest extends TestCase {

	/**
	 * The validator under test.
	 *
	 * @return ValidateObject The validator.
	 */
	private function validator(): ValidateObject {
		return new ValidateObject(
			schemas: new ValidationSchemaSource(config: $this->createMock(IAppConfig::class), schemaMapper: $this->createMock(SchemaMapper::class), urlGenerator: $this->createMock(IURLGenerator::class)),
			lookups: new ValidationLookups(objectMapper: $this->createMock(MagicMapper::class), userManager: $this->createMock(IUserManager::class)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end validator()

	/**
	 * A schema with one immutable date property and one ordinary one.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setTitle('Besluit');
		$schema->setProperties(
			[
				'vastgesteldOp' => [
					'type' => 'string',
					'format' => 'date',
					Schema::IMMUTABLE_PROPERTY_KEYWORD => true,
				],
				'toelichting' => ['type' => 'string'],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * A vastgesteld besluit keeps its date.
	 *
	 * @return void
	 */
	public function testChangingAnImmutablePropertyIsRefused(): void {
		$violations = $this->validator()->validateImmutableConstraints(
			check: new WriteConstraintCheck(incoming: ['vastgesteldOp' => '2026-09-15'], stored: ['vastgesteldOp' => '2026-03-01']),
			schema: $this->schema()
		);

		$this->assertCount(1, $violations);
		$this->assertSame('vastgesteldOp', $violations[0]['property']);
		$this->assertStringContainsString('vastgesteldOp', $violations[0]['message']);
	}//end testChangingAnImmutablePropertyIsRefused()

	/**
	 * An unset immutable property can still be set, once.
	 *
	 * ⚠️ THE test. This is the whole difference from `readOnly`, which refuses
	 * every value that differs from what is stored — including the first one,
	 * so a property nobody filled in on create could never be filled in at all.
	 * An `immutable` that behaved like `readOnly` would pass every other test
	 * in this file.
	 *
	 * @return void
	 */
	public function testAnUnsetImmutablePropertyCanStillBeSet(): void {
		$violations = $this->validator()->validateImmutableConstraints(
			check: new WriteConstraintCheck(incoming: ['vastgesteldOp' => '2026-09-15'], stored: ['vastgesteldOp' => null, 'toelichting' => 'concept']),
			schema: $this->schema()
		);

		$this->assertSame([], $violations);
	}//end testAnUnsetImmutablePropertyCanStillBeSet()

	/**
	 * And once it is set, the next change is refused.
	 *
	 * @return void
	 */
	public function testTheSecondChangeIsRefused(): void {
		$schema = $this->schema();

		$first = $this->validator()->validateImmutableConstraints(
			check: new WriteConstraintCheck(incoming: ['vastgesteldOp' => '2026-09-15'], stored: ['vastgesteldOp' => '']),
			schema: $schema
		);
		$this->assertSame([], $first);

		$second = $this->validator()->validateImmutableConstraints(
			check: new WriteConstraintCheck(incoming: ['vastgesteldOp' => '2026-10-01'], stored: ['vastgesteldOp' => '2026-09-15']),
			schema: $schema
		);
		$this->assertCount(1, $second);
	}//end testTheSecondChangeIsRefused()

	/**
	 * Rewriting the same value is not a change.
	 *
	 * A form that posts every field back would otherwise be unable to edit any
	 * other property of a record with an immutable one.
	 *
	 * @return void
	 */
	public function testRewritingTheSameValueIsAccepted(): void {
		$violations = $this->validator()->validateImmutableConstraints(
			check: new WriteConstraintCheck(incoming: ['vastgesteldOp' => '2026-03-01', 'toelichting' => 'nieuw'], stored: ['vastgesteldOp' => '2026-03-01', 'toelichting' => 'oud']),
			schema: $this->schema()
		);

		$this->assertSame([], $violations);
	}//end testRewritingTheSameValueIsAccepted()

	/**
	 * A property that is not declared immutable is left alone.
	 *
	 * The control. A check that refused every change would pass the two
	 * refusal tests above and be indistinguishable from one that reads the
	 * keyword.
	 *
	 * @return void
	 */
	public function testAnOrdinaryPropertyIsNotAffected(): void {
		$violations = $this->validator()->validateImmutableConstraints(
			check: new WriteConstraintCheck(incoming: ['toelichting' => 'nieuw'], stored: ['toelichting' => 'oud']),
			schema: $this->schema()
		);

		$this->assertSame([], $violations);
	}//end testAnOrdinaryPropertyIsNotAffected()

	/**
	 * Creating an object is never refused: there is no prior value to violate.
	 *
	 * @return void
	 */
	public function testCreateIsNotAffected(): void {
		$violations = $this->validator()->validateImmutableConstraints(
			check: new WriteConstraintCheck(incoming: ['vastgesteldOp' => '2026-09-15'], stored: []),
			schema: $this->schema()
		);

		$this->assertSame([], $violations);
	}//end testCreateIsNotAffected()
}//end class
