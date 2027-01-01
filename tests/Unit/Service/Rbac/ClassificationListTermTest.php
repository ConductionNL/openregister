<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\ClassificationCaller;
use OCA\OpenRegister\Service\Rbac\ClassificationListTerm;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use OCA\OpenRegister\Service\Rbac\ClearanceResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The list path admits only the labels a caller may see, as an `IN` block.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-read-above-a-callers-clearance-is-refused-on-both-layers
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ClassificationListTerm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationScale::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationLimits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClearanceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ClassificationListTermTest extends TestCase {

	private const LEVELS = ['openbaar', 'intern', 'vertrouwelijk', 'geheim'];

	/**
	 * A schema with the four-level block, or without one.
	 *
	 * @param bool $classified Whether the schema declares the block.
	 *
	 * @return Schema
	 */
	private static function schema(bool $classified = true, array $extra = []): Schema {
		$schema = new Schema();
		$schema->setSlug('document');
		$schema->setProperties(['vertrouwelijkheidaanduiding' => ['type' => 'string']]);
		if ($classified === true) {
			$schema->setConfiguration(
				[
					ClassificationScale::ANNOTATION => [
						'property' => 'vertrouwelijkheidaanduiding',
						'levels' => self::LEVELS,
						'clearances' => [['group' => 'juristen', 'level' => 'geheim'], ['group' => 'medewerkers', 'level' => 'intern']],
						'default' => 'openbaar',
						'ceilings' => [['scope' => 'public', 'atOrAbove' => 'intern']],
					] + $extra,
				]
			);
		}

		return $schema;
	}

	/**
	 * The block for one caller.
	 *
	 * @param string|null        $userId The caller.
	 * @param array<int, string> $groups Their groups.
	 * @param string             $action The action.
	 * @param bool               $classified Whether the schema declares the block.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function blockFor(?string $userId, array $groups, string $action = 'read', bool $classified = true): ?array {
		return (new ClassificationListTerm(clearances: new ClearanceResolver(logger: new NullLogger())))->matchBlock(
			schema: self::schema(classified: $classified),
			caller: new ClassificationCaller(userId: $userId, groups: $groups, action: $action)
		);
	}

	/**
	 * A schema without the block narrows nothing.
	 *
	 * @return void
	 */
	public function testASchemaWithoutTheBlockNarrowsNothing(): void {
		$this->assertNull(self::blockFor(userId: 'ann', groups: ['medewerkers'], classified: false));
	}

	/**
	 * A caller cleared to `intern` lists only the labels at or below it.
	 *
	 * @return void
	 */
	public function testAReadAdmitsTheLabelsAtOrBelowTheClearance(): void {
		$this->assertSame(
			['vertrouwelijkheidaanduiding' => ['$in' => ['openbaar', 'intern']]],
			self::blockFor(userId: 'ann', groups: ['medewerkers'])
		);
	}

	/**
	 * An unmapped caller takes the default, the lowest level here.
	 *
	 * @return void
	 */
	public function testAnUnmappedCallerListsAtTheDefault(): void {
		$this->assertSame(
			['vertrouwelijkheidaanduiding' => ['$in' => ['openbaar']]],
			self::blockFor(userId: 'bob', groups: ['elsewhere'])
		);
	}

	/**
	 * A caller cleared to the top needs no term: every row, unlabelled ones included, is theirs to see.
	 *
	 * @return void
	 */
	public function testACallerClearedToTheTopIsNotNarrowed(): void {
		$this->assertNull(self::blockFor(userId: 'cas', groups: ['medewerkers', 'juristen']));
	}

	/**
	 * A clearance does not narrow a write list; only a ceiling would, and it holds for anonymous callers only.
	 *
	 * @return void
	 */
	public function testANonReadActionOfASignedInCallerIsNotNarrowed(): void {
		$this->assertNull(self::blockFor(userId: 'bob', groups: [], action: 'update'));
	}

	/**
	 * An anonymous caller loses the labels at or above the ceiling on `public`, on every action.
	 *
	 * @return void
	 */
	public function testACeilingRemovesItsLabelsFromAnAnonymousList(): void {
		$this->assertSame(['vertrouwelijkheidaanduiding' => ['$in' => ['openbaar']]], self::blockFor(userId: null, groups: []));
		$this->assertSame(
			['vertrouwelijkheidaanduiding' => ['$in' => ['openbaar']]],
			self::blockFor(userId: null, groups: [], action: 'update'),
			'a ceiling refuses its scope on every action, not only a read'
		);
	}

	/**
	 * A ceiling at the lowest level leaves an anonymous caller no label at all: an empty list, never null.
	 *
	 * @return void
	 */
	public function testACeilingAtTheBottomAdmitsNoLabel(): void {
		$schema = self::schema();
		$config = $schema->getConfiguration();
		$config[ClassificationScale::ANNOTATION]['ceilings'] = [['scope' => 'public', 'atOrAbove' => 'openbaar']];
		$schema->setConfiguration($config);

		$block = (new ClassificationListTerm(clearances: new ClearanceResolver(logger: new NullLogger())))->matchBlock(
			schema: $schema,
			caller: new ClassificationCaller(userId: null, groups: [], action: 'read')
		);

		$this->assertSame(['vertrouwelijkheidaanduiding' => ['$in' => []]], $block);
	}

	/**
	 * An administrator lists everything on a default scale and at their group clearance on a binding one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	public function testABindingScaleNarrowsAnAdministratorToTheirGroups(): void {
		$term    = new ClassificationListTerm(clearances: new ClearanceResolver(logger: new NullLogger()));
		$admin   = new ClassificationCaller(userId: 'beheer', groups: ['admin', 'medewerkers'], action: 'read', administrator: true);
		$binding = self::schema(extra: [ClassificationScale::ADMINISTRATOR_CLEARANCE => 'groups']);

		$this->assertNull($term->matchBlock(schema: self::schema(), caller: $admin));
		$this->assertSame(
			['vertrouwelijkheidaanduiding' => ['$in' => ['openbaar', 'intern']]],
			$term->matchBlock(schema: $binding, caller: $admin)
		);
		$this->assertNull(
			$term->matchBlock(schema: $binding, caller: new ClassificationCaller(userId: 'beheer', groups: ['admin', 'juristen'], action: 'read', administrator: true))
		);
	}

	/**
	 * Only a block declaring `administratorClearance: groups` binds administrators.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	public function testBindsAdministratorsReadsTheBlock(): void {
		$term = new ClassificationListTerm(clearances: new ClearanceResolver(logger: new NullLogger()));

		$this->assertFalse($term->bindsAdministrators(schema: self::schema(classified: false)));
		$this->assertFalse($term->bindsAdministrators(schema: self::schema()));
		$this->assertFalse($term->bindsAdministrators(schema: self::schema(extra: [ClassificationScale::ADMINISTRATOR_CLEARANCE => 'top'])));
		$this->assertTrue($term->bindsAdministrators(schema: self::schema(extra: [ClassificationScale::ADMINISTRATOR_CLEARANCE => 'groups'])));
	}
}
