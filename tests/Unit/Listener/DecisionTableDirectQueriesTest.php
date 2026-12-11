<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Listener\DecisionTableValidationListener;
use OCA\OpenRegister\Service\Dmn\DecisionTableValidator;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Service\Dmn\DecisionTableStoreTest;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The two public questions the bulk writer asks the decision-table guard directly:
 * problemsOf (what stops a row from being stored) and isDecisionTableRef (is it a table at all).
 *
 * @spec openspec/specs/flow-decision-tables/spec.md
 */
class DecisionTableDirectQueriesTest extends TestCase {

	/**
	 * A listener over a schema and register read that answer a slug, '' (missing) or throw (unreadable).
	 *
	 * @param string|null|false   $schemaSlug   Slug, null for missing, false for unreadable.
	 * @param string|null|false   $registerSlug Slug, null for missing, false for unreadable.
	 * @param array|RuntimeException $sameKey   Rows the key search finds, or the failure it throws.
	 *
	 * @return DecisionTableValidationListener
	 */
	private function listener(string|null|false $schemaSlug, string|null|false $registerSlug = 'decision-tables', array|RuntimeException $sameKey = []): DecisionTableValidationListener {
		$schemas = $this->createMock(SchemaMapper::class);
		$this->answer($schemas, $schemaSlug, new Schema());
		$registers = $this->createMock(RegisterMapper::class);
		$this->answer($registers, $registerSlug, new Register());
		$objects = $this->createMock(ObjectService::class);
		if ($sameKey instanceof RuntimeException) {
			$objects->method('searchObjectsBySlug')->willThrowException($sameKey);
		} else {
			$objects->method('searchObjectsBySlug')->willReturn($sameKey);
		}

		return new DecisionTableValidationListener($schemas, new DecisionTableValidator(), $objects, $registers);
	}//end listener()

	private function answer(object $mapper, string|null|false $slug, Schema|Register $entity): void {
		if ($slug === null) {
			$mapper->method('find')->willThrowException(new DoesNotExistException('none'));
			return;
		}

		if ($slug === false) {
			$mapper->method('find')->willThrowException(new RuntimeException('database is down'));
			return;
		}

		$entity->setSlug($slug);
		$mapper->method('find')->willReturn($entity);
	}//end answer()

	private function stored(string $uuid, array $data): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid($uuid);
		$row->setObject($data);
		return $row;
	}//end stored()

	public function testATableInTheDecisionTablesRegisterIsATable(): void {
		$this->assertTrue($this->listener('decision-table')->isDecisionTableRef('7', '3'));
	}//end testATableInTheDecisionTablesRegisterIsATable()

	public function testAnotherSchemaIsNoTable(): void {
		$this->assertFalse($this->listener('invoice')->isDecisionTableRef('7', '3'));
	}//end testAnotherSchemaIsNoTable()

	public function testTheSameSlugInAnotherRegisterIsNoTable(): void {
		$this->assertFalse($this->listener('decision-table', 'buildiq')->isDecisionTableRef('7', '3'));
	}//end testTheSameSlugInAnotherRegisterIsNoTable()

	public function testAMissingOrEmptyReferenceIsNoTable(): void {
		$this->assertFalse($this->listener(null)->isDecisionTableRef('7', '3'));
		$this->assertFalse($this->listener('decision-table', null)->isDecisionTableRef('7', '3'));
		$this->assertFalse($this->listener('decision-table')->isDecisionTableRef(null, '3'));
		$this->assertFalse($this->listener('decision-table')->isDecisionTableRef('', '3'));
		$this->assertFalse($this->listener('decision-table')->isDecisionTableRef('7', null));
	}//end testAMissingOrEmptyReferenceIsNoTable()

	public function testAnUnreadableSchemaOrRegisterCannotBeTold(): void {
		$this->assertNull($this->listener(false)->isDecisionTableRef('7', '3'));
		$this->assertNull($this->listener('decision-table', false)->isDecisionTableRef('7', '3'));
		// The register is only read once the schema is the table's.
		$this->assertFalse($this->listener('invoice', false)->isDecisionTableRef('7', '3'));
	}//end testAnUnreadableSchemaOrRegisterCannotBeTold()

	public function testTheReferencesAreReadWithoutRbacOrTenancy(): void {
		$schema = new Schema();
		$schema->setSlug('decision-table');
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->expects($this->once())->method('find')->with('dt-schema', [], false, false)->willReturn($schema);
		$register = new Register();
		$register->setSlug('decision-tables');
		$registers = $this->createMock(RegisterMapper::class);
		$registers->expects($this->once())->method('find')->with('dt-register', false, false)->willReturn($register);
		$listener = new DecisionTableValidationListener($schemas, new DecisionTableValidator(), $this->createMock(ObjectService::class), $registers);

		$this->assertTrue($listener->isDecisionTableRef('dt-schema', 'dt-register'));
	}//end testTheReferencesAreReadWithoutRbacOrTenancy()

	public function testAnotherObjectHasNoProblemsToReport(): void {
		$this->assertNull($this->listener('invoice')->problemsOf(new ObjectRef('3', '7', ''), ['anything' => true]));
	}//end testAnotherObjectHasNoProblemsToReport()

	public function testAValidNewTableHasNoProblems(): void {
		$this->assertSame([], $this->listener('decision-table')->problemsOf(new ObjectRef('3', '7', ''), DecisionTableStoreTest::shippingTable()));
	}//end testAValidNewTableHasNoProblems()

	public function testAnUncheckableRowReportsOneProblem(): void {
		$problems = $this->listener(false)->problemsOf(new ObjectRef('3', '7', ''), DecisionTableStoreTest::shippingTable());
		$this->assertCount(1, $problems);
		$this->assertStringContainsString('its schema or register could not be read', $problems[0]);
	}//end testAnUncheckableRowReportsOneProblem()

	public function testAnUnrunnableTableReportsTheValidatorsProblems(): void {
		$table = DecisionTableStoreTest::shippingTable();
		$table['rules'][0]['inputEntries'] = [];
		$problems = $this->listener('decision-table')->problemsOf(new ObjectRef('3', '7', ''), $table);
		$this->assertSame((new DecisionTableValidator())->validate(table: $table), $problems);
		$this->assertNotSame([], $problems);
	}//end testAnUnrunnableTableReportsTheValidatorsProblems()

	public function testAKeyAnotherTableCarriesIsAProblem(): void {
		$table = DecisionTableStoreTest::shippingTable();
		$other = $this->stored('u-2', $table);
		$problems = $this->listener('decision-table', 'decision-tables', [$other])->problemsOf(new ObjectRef('3', '7', ''), $table);
		$this->assertSame(['the key "parcel-carrier" is already used by decision table u-2'], $problems);
	}//end testAKeyAnotherTableCarriesIsAProblem()

	public function testTheRowItselfAndRowsWithoutTheKeyAreNoClash(): void {
		$table = DecisionTableStoreTest::shippingTable();
		$self = $this->stored('u-1', $table);
		$looseHit = $this->stored('u-3', ['key' => 'something-else']);
		$noData = $this->stored('u-4', []);
		$listener = $this->listener('decision-table', 'decision-tables', [$self, $looseHit, $noData]);
		$this->assertSame([], $listener->problemsOf(new ObjectRef('3', '7', 'u-1'), $table));
	}//end testTheRowItselfAndRowsWithoutTheKeyAreNoClash()

	public function testAKeyWithSurroundingSpaceMatchesTheTrimmedKey(): void {
		$table = DecisionTableStoreTest::shippingTable();
		$other = $this->stored('u-2', ['key' => '  parcel-carrier ']);
		$table['key'] = ' parcel-carrier';
		$problems = $this->listener('decision-table', 'decision-tables', [$other])->problemsOf(new ObjectRef('3', '7', 'u-1'), $table);
		$this->assertContains('the key "parcel-carrier" is already used by decision table u-2', $problems);
	}//end testAKeyWithSurroundingSpaceMatchesTheTrimmedKey()

	public function testAKeySearchThatFailsIsAProblem(): void {
		$table = DecisionTableStoreTest::shippingTable();
		$problems = $this->listener('decision-table', 'decision-tables', new RuntimeException('down'))->problemsOf(new ObjectRef('3', '7', 'u-1'), $table);
		$this->assertSame(['the key "parcel-carrier" could not be checked against the tables already stored'], $problems);
	}//end testAKeySearchThatFailsIsAProblem()

	public function testATableWithoutAKeyIsNotSearched(): void {
		$table = DecisionTableStoreTest::shippingTable();
		unset($table['key']);
		$listener = $this->listener('decision-table', 'decision-tables', new RuntimeException('must not search'));
		$problems = $listener->problemsOf(new ObjectRef('3', '7', 'u-1'), $table);
		$this->assertNotContains('the key "" could not be checked against the tables already stored', $problems);
	}//end testATableWithoutAKeyIsNotSearched()
}//end class
