<?php

/**
 * Tests for the evidence MandateEvidence gives of a held mandate.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;
use OCA\OpenRegister\Service\Rbac\MandateEvidence;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Who holds a verb on a subject or schema, and what granted it: a rule, an app's own vote, or nothing named.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\MandateEvidence::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ProvenanceRequest::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Task::class)]
final class MandateEvidenceProvenanceTest extends TestCase {

	/**
	 * A task about a subject object, in a register, or about a schema.
	 *
	 * @param string|null $objectUuid The subject object.
	 * @param int|null    $registerId The register the subject lives in.
	 * @param int|null    $schemaId   The schema.
	 *
	 * @return Task The task.
	 */
	private static function taskAbout(?string $objectUuid, ?int $registerId, ?int $schemaId): Task {
		$task = new Task();
		$task->setObjectUuid($objectUuid);
		$task->setRegisterId($registerId);
		$task->setSchemaId($schemaId);

		return $task;
	}//end taskAbout()

	/**
	 * The subject's uuid.
	 *
	 * @var string
	 */
	private const SUBJECT = '0b5e7a10-0000-4000-8000-00000000000a';

	private PermissionHandlerInterface&MockObject $permissions;

	private ObjectOperationsInterface&MockObject $objects;

	private SchemaMapperInterface&MockObject $schemas;

	private PermissionCatalogueInterface&MockObject $catalogue;

	private Schema $schema;

	/**
	 * The permission asks the handler received.
	 *
	 * @var PermissionAsk[]
	 */
	private array $asks = [];

	/**
	 * The schema ids the catalog was asked for.
	 *
	 * @var array<int, string|int>
	 */
	private array $schemaLookups = [];

	/**
	 * Build the collaborators around schema 12 and a subject in register 4.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->asks = [];
		$this->schemaLookups = [];
		$this->schema = new Schema();
		$this->schema->setId(12);
		$this->schema->setSlug('besluit');

		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->permissions->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask): bool {
				$this->asks[] = $ask;
				return $ask->userId === 'chris';
			}
		);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->schemas->method('find')->willReturnCallback(
			function (string|int $id): Schema {
				$this->schemaLookups[] = $id;
				return $this->schema;
			}
		);
		$this->catalogue = $this->createMock(PermissionCatalogueInterface::class);
		$this->catalogue->method('isGrantable')->willReturn(true);
	}//end setUp()

	/**
	 * The evidence source over the fakes.
	 *
	 * @return MandateEvidence The source.
	 */
	private function mandates(): MandateEvidence {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($this->schemas);

		return new MandateEvidence(permissions: $this->permissions, objects: $this->objects, catalog: $catalog, catalogue: $this->catalogue);
	}//end mandates()

	/**
	 * A subject object in register 4 of schema 12.
	 *
	 * @return ObjectEntity The subject.
	 */
	private static function subject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(self::SUBJECT);
		$object->setRegister('4');
		$object->setSchema('12');

		return $object;
	}//end subject()

	/**
	 * A rule-granted verb on a subject is evidenced by the role and the rule's end date, asked about that subject.
	 *
	 * @return void
	 */
	public function testARuleGrantNamesItsRoleAndEndDate(): void {
		$this->objects->expects($this->once())->method('find')->willReturnCallback(
			function (string|int $id, ?ObjectFindOptions $options, bool $_rbac, bool $_multitenancy): ObjectEntity {
				$this->assertSame(self::SUBJECT, $id);
				$this->assertFalse($_rbac, 'the subject is read without the caller\'s rights');
				$this->assertFalse($_multitenancy);
				$this->assertSame(4, $options?->register);
				return self::subject();
			}
		);
		$this->permissions->method('provenanceFor')->willReturnCallback(
			function (ProvenanceRequest $request): array {
				$this->assertSame(['decide'], $request->actions);
				$this->assertSame('chris', $request->userId);
				$this->assertSame(self::SUBJECT, $request->object?->getUuid());
				return ['decide' => ['granted' => true, 'source' => 'schema', 'role' => 'teamleider', 'rule' => ['group' => 'teamleiders', 'until' => '2026-12-31']]];
			}
		);

		$evidence = $this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: '  ' . self::SUBJECT . ' ', registerId: 4, schemaId: 99));

		$this->assertSame(['verb' => 'decide', 'source' => 'schema', 'rule' => 'teamleider', 'until' => '2026-12-31'], $evidence);
		$this->assertSame(['12'], $this->schemaLookups, 'the subject\'s schema wins over the one named');
		$this->assertSame('4', $this->asks[0]->register);
		$this->assertSame('decide', $this->asks[0]->action);
	}//end testARuleGrantNamesItsRoleAndEndDate()

	/**
	 * Without a role the rule itself is the evidence; a rule without a usable end date has none.
	 *
	 * @return void
	 */
	public function testWithoutARoleTheRuleIsTheEvidence(): void {
		$this->permissions->method('provenanceFor')->willReturnOnConsecutiveCalls(
			['decide' => ['granted' => true, 'source' => 'object', 'rule' => ['user' => 'chris']]],
			['decide' => ['granted' => true, 'source' => 'object', 'rule' => ['user' => 'chris', 'until' => ['2026']]]],
			['decide' => ['granted' => true, 'rule' => 'admin']]
		);

		$first = $this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: null, registerId: 4, schemaId: 12));
		$second = $this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: '', registerId: null, schemaId: 12));
		$third = $this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: null, registerId: null, schemaId: 12));

		$this->assertSame(['verb' => 'decide', 'source' => 'object', 'rule' => ['user' => 'chris'], 'until' => null], $first);
		$this->assertNull($second['until']);
		$this->assertSame(['verb' => 'decide', 'source' => 'none', 'rule' => 'admin', 'until' => null], $third);
		$this->assertSame('4', $this->asks[0]->register, 'a named register stands in for a missing subject');
		$this->assertNull($this->asks[1]->register);
		$this->assertNull($this->asks[0]->object);
	}//end testWithoutARoleTheRuleIsTheEvidence()

	/**
	 * A verb granted by no rule but declared by an app as its own is evidenced as the app's custom vote.
	 *
	 * @return void
	 */
	public function testAnAppsOwnVerbIsEvidencedAsItsVote(): void {
		$this->permissions->method('provenanceFor')->willReturn(['inspect' => ['granted' => false, 'source' => 'none']]);
		$this->catalogue->method('declarationFor')->with('inspect')->willReturn(['canonical' => false, 'app' => 'dossiq']);

		$this->assertSame(
			['verb' => 'inspect', 'source' => MandateEvidence::SOURCE_CUSTOM, 'rule' => null, 'until' => null, 'app' => 'dossiq'],
			$this->mandates()->evidence(verb: 'inspect', uid: 'chris', task: self::taskAbout(objectUuid: null, registerId: null, schemaId: 12))
		);
	}//end testAnAppsOwnVerbIsEvidencedAsItsVote()

	/**
	 * A canonical verb held without a named rule is evidenced by its source alone.
	 *
	 * @return void
	 */
	public function testACanonicalVerbWithoutARuleIsEvidencedByItsSourceAlone(): void {
		$this->permissions->method('provenanceFor')->willReturn([]);
		$this->catalogue->method('declarationFor')->willReturnOnConsecutiveCalls(['canonical' => true, 'app' => 'openregister'], null);

		$expected = ['verb' => 'read', 'source' => 'none', 'rule' => null, 'until' => null];
		$this->assertSame($expected, $this->mandates()->evidence(verb: 'read', uid: 'chris', task: self::taskAbout(objectUuid: null, registerId: null, schemaId: 12)));
		$this->assertSame($expected, $this->mandates()->evidence(verb: 'read', uid: 'chris', task: self::taskAbout(objectUuid: null, registerId: null, schemaId: 12)));
	}//end testACanonicalVerbWithoutARuleIsEvidencedByItsSourceAlone()

	/**
	 * A person who does not hold the verb has no evidence, and no provenance is asked.
	 *
	 * @return void
	 */
	public function testSomebodyWhoDoesNotHoldItHasNone(): void {
		$this->permissions->expects($this->never())->method('provenanceFor');

		$this->assertNull($this->mandates()->evidence(verb: 'decide', uid: 'mallory', task: self::taskAbout(objectUuid: null, registerId: null, schemaId: 12)));
		$this->assertSame('mallory', $this->asks[0]->userId);
	}//end testSomebodyWhoDoesNotHoldItHasNone()

	/**
	 * Without a subject or a named schema there is nothing to check against: not held, nothing asked.
	 *
	 * @return void
	 */
	public function testNoSubjectAndNoSchemaIsNotHeld(): void {
		$this->assertNull($this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: null, registerId: 4, schemaId: null)));
		$this->assertSame([], $this->asks);
		$this->assertSame([], $this->schemaLookups);
	}//end testNoSubjectAndNoSchemaIsNotHeld()

	/**
	 * A subject without a schema falls back to the named one; without either it is not held.
	 *
	 * @return void
	 */
	public function testASubjectWithoutASchemaFallsBackToTheNamedOne(): void {
		$bare = new ObjectEntity();
		$bare->setUuid(self::SUBJECT);
		$this->objects->method('find')->willReturn($bare);
		$this->permissions->method('provenanceFor')->willReturn(['decide' => ['granted' => true, 'source' => 'schema', 'role' => 'x']]);

		$this->assertNotNull($this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: self::SUBJECT, registerId: null, schemaId: 12)));
		$this->assertSame(['12'], $this->schemaLookups);
		$this->assertNull($this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: self::SUBJECT, registerId: null, schemaId: null)));
	}//end testASubjectWithoutASchemaFallsBackToTheNamedOne()

	/**
	 * A loaded subject without a register is asked about in the named register; with one, its own register wins.
	 *
	 * @return void
	 */
	public function testASubjectWithoutARegisterIsAskedAboutInTheNamedOne(): void {
		$bare = new ObjectEntity();
		$bare->setUuid(self::SUBJECT);
		$bare->setSchema('12');
		$this->objects->method('find')->willReturnOnConsecutiveCalls($bare, self::subject());
		$this->permissions->method('provenanceFor')->willReturn(['decide' => ['granted' => true, 'source' => 'schema', 'role' => 'x']]);

		$this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: self::SUBJECT, registerId: 7, schemaId: null));
		$this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: self::SUBJECT, registerId: 7, schemaId: null));

		$this->assertSame('7', $this->asks[0]->register);
		$this->assertSame($bare, $this->asks[0]->object);
		$this->assertSame('4', $this->asks[1]->register);
	}//end testASubjectWithoutARegisterIsAskedAboutInTheNamedOne()

	/**
	 * A subject that is named but cannot be loaded throws, so the caller refuses instead of guessing.
	 *
	 * @return void
	 */
	public function testANamedSubjectThatCannotBeLoadedThrows(): void {
		$this->objects->method('find')->willReturn(null);
		$this->permissions->expects($this->never())->method('hasPermission');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The subject ' . self::SUBJECT . ' could not be loaded.');

		$this->mandates()->evidence(verb: 'decide', uid: 'chris', task: self::taskAbout(objectUuid: self::SUBJECT, registerId: 4, schemaId: 12));
	}//end testANamedSubjectThatCannotBeLoadedThrows()
}//end class
