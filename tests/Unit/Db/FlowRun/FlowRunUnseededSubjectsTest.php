<?php

/**
 * FlowRunUnseededSubjects: the repair step's read of the runs still to seed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\FlowRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\FlowRun;

use OCA\OpenRegister\Db\FlowRun\FlowRunUnseededSubjects;
use OCA\OpenRegister\Tests\Unit\Db\RecordsQueries;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The read filters in SQL and pages by id.
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowRun\FlowRunUnseededSubjects::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
final class FlowRunUnseededSubjectsTest extends TestCase {
	use RecordsQueries;

	/**
	 * Only runs without subjects and with a subject uuid, after the given id, ascending, one page, no offset.
	 *
	 * @spec openspec/changes/seed-run-subjects-reads-unseeded/specs/upgrade-performance/spec.md
	 *
	 * @return void
	 */
	public function testUnseededRunsAreFilteredInSqlAndPagedById(): void {
		$this->results = [[['id' => 41, 'uuid' => 'run-41', 'subject_uuid' => 'obj-41']]];

		$runs = (new FlowRunUnseededSubjects($this->recordingDb()))->page(40, 500);

		$this->assertCount(1, $runs);
		$this->assertSame(41, $runs[0]->getId());
		$this->assertSame('obj-41', $runs[0]->getSubjectUuid());
		$sql = $this->sql(0);
		// An exact list, so neither `*` nor a large JSON column (`log`, `context`, `items`, ...) can be added without this going red.
		$this->assertStringContainsString('select(id, uuid, subjects, subject_uuid, subject_register, subject_schema)', $sql);
		$this->assertStringContainsString('from(openregister_flow_runs)', $sql);
		$this->assertStringContainsString('where(isNull(subjects))', $sql);
		$this->assertStringContainsString('andWhere(isNotNull(subject_uuid))', $sql);
		$this->assertContains('', $this->boundValues(), 'an empty subject uuid is excluded too');
		$this->assertMatchesRegularExpression('/andWhere\(neq\(subject_uuid, :p\d+\)\)/', $sql);
		$this->assertStringContainsString('orderBy(id, ASC)', $sql);
		$this->assertStringContainsString('setMaxResults(500)', $sql);
		$this->assertStringNotContainsString('setFirstResult', $sql, 'keyset, never an offset');
		$this->assertContains([40, IQueryBuilder::PARAM_INT], $this->params);
	}//end testUnseededRunsAreFilteredInSqlAndPagedById()

	/**
	 * An instance seeded before gets an empty page.
	 *
	 * @spec openspec/changes/seed-run-subjects-reads-unseeded/specs/upgrade-performance/spec.md
	 *
	 * @return void
	 */
	public function testNothingLeftToSeedIsAnEmptyPage(): void {
		$this->results = [[]];

		$this->assertSame([], (new FlowRunUnseededSubjects($this->recordingDb()))->page(0, 500));
	}//end testNothingLeftToSeedIsAnEmptyPage()
}//end class
