<?php

/**
 * ReportConditionCount relation path tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportClassifier;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A classify rule reads a target held on a related object, once per section.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportClassifier::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
final class ReportConditionCountRelationTest extends TestCase {

	/**
	 * The reader the counter reads cases and case types through.
	 *
	 * @var ReportRowReader&MockObject
	 */
	private ReportRowReader&MockObject $reader;

	/**
	 * The related schema slugs the caller may not read.
	 *
	 * @var array<int, string>
	 */
	private array $unreadable = [];

	/**
	 * The reads made, in order: schema slug, ids asked for and fields.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $reads = [];

	/**
	 * The cases: each with a relation to a case type, and the days it took.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $cases = [];

	/**
	 * Build the reader over two case types and the cases given per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$register = new Register();
		$register->setId(4);
		$register->setSchemas([12, 13]);
		$cases = new Schema();
		$cases->setId(12);
		$cases->setSlug('cases');
		$cases->setProperties(['caseType' => ['type' => 'string', '$ref' => '#/components/schemas/case-types'], 'days' => ['type' => 'integer']]);
		$types = [
			['@self' => ['uuid' => 't-fast'], 'normDays' => 5],
			['@self' => ['uuid' => 't-slow'], 'normDays' => 30],
		];

		$this->reader = $this->createMock(ReportRowReader::class);
		$this->reader->method('pair')->willReturnCallback(
			static function (string $registerRef, string $schemaRef) use ($register, $cases): array {
				$schema = $cases;
				if ($schemaRef !== 'cases') {
					$schema = new Schema();
					$schema->setId(13);
					$schema->setSlug($schemaRef);
				}

				return [$register, $schema];
			}
		);
		$this->reader->method('rows')->willReturnCallback(
			function (Register $register, Schema $schema, array $filter, array $fields) use ($types): Generator {
				$this->reads[] = ['schema' => (string)$schema->getSlug(), 'ids' => ($filter['_ids'] ?? null), 'fields' => $fields];
				if (in_array((string)$schema->getSlug(), $this->unreadable, true) === true) {
					throw new NotAuthorizedException(message: 'no');
				}

				if ((string)$schema->getSlug() === 'case-types') {
					$wanted = $filter['_ids'];
					yield from array_values(array_filter($types, static fn (array $type): bool => in_array($type['@self']['uuid'], $wanted, true)));
					return;
				}

				yield from $this->cases;
			}
		);
	}//end setUp()

	/**
	 * The label counts of a classifier that compares a case's days with its type's norm.
	 *
	 * @return array<string, array<string, int>>
	 */
	private function labelCounts(): array {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'cases']], []);
		$period = new ReportPeriod('2026-01-01', '2026-12-31');
		$scope = new ReportReadScope($source, new ReportReadWindow($period, new DateTimeImmutable('2026-12-25', new DateTimeZone('UTC'))));
		$rules = [
			['label' => 'In norm', 'condition' => 'days <= caseType.normDays'],
			['label' => 'Over norm', 'condition' => 'days > caseType.normDays'],
		];
		$classifier = new ReportClassifier(section: ['rules' => $rules, 'otherwise' => 'Unknown']);
		$counter = new ReportConditionCount(reader: $this->reader);

		return $counter->labelCounts(scope: $scope, classifier: $classifier);
	}//end labelCounts()

	/**
	 * Each case is judged against the norm of its own case type, read once for all cases.
	 *
	 * @return void
	 */
	public function testEachCaseIsJudgedAgainstItsOwnCaseTypesNorm(): void {
		$this->cases = [
			['days' => 4, 'caseType' => 't-fast'],
			['days' => 8, 'caseType' => 't-fast'],
			['days' => 8, 'caseType' => 't-slow'],
			['days' => 31, 'caseType' => ['id' => 't-slow']],
		];

		$this->assertSame(['' => ['In norm' => 2, 'Over norm' => 2]], $this->labelCounts());
		$this->assertSame(['cases', 'case-types'], array_column($this->reads, 'schema'));
		$this->assertSame(['days', 'caseType'], $this->reads[0]['fields']);
		$this->assertSame(['t-fast', 't-slow'], $this->reads[1]['ids']);
		$this->assertSame(['normDays'], $this->reads[1]['fields']);
	}//end testEachCaseIsJudgedAgainstItsOwnCaseTypesNorm()

	/**
	 * A case without a case type, or with one the reader may not read, matches no comparison.
	 *
	 * @return void
	 */
	public function testAMissingRelationMatchesNoRule(): void {
		$this->cases = [
			['days' => 4, 'caseType' => null],
			['days' => 4, 'caseType' => ''],
			['days' => 4],
		];

		$this->assertSame(['' => ['Unknown' => 3]], $this->labelCounts());
		$this->assertSame(['cases'], array_column($this->reads, 'schema'));
	}//end testAMissingRelationMatchesNoRule()

	/**
	 * When the related schema is not readable by the caller, no case matches and nothing leaks.
	 *
	 * @return void
	 */
	public function testAnUnreadableRelationMatchesNoRule(): void {
		$this->unreadable = ['case-types'];
		$this->cases = [['days' => 4, 'caseType' => 't-fast']];

		$this->assertSame(['' => ['Unknown' => 1]], $this->labelCounts());
	}//end testAnUnreadableRelationMatchesNoRule()

	/**
	 * Without relation paths in a rule, only the section's own objects are read.
	 *
	 * @return void
	 */
	public function testARuleWithoutRelationPathsReadsNoRelatedObjects(): void {
		$this->cases = [['days' => 4, 'caseType' => 't-fast']];
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'cases']], []);
		$window = new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-12-31'), new DateTimeImmutable('2026-12-25', new DateTimeZone('UTC')));
		$scope = new ReportReadScope($source, $window);
		$classifier = new ReportClassifier(section: ['rules' => [['label' => 'Quick', 'condition' => 'days <= 5']]]);
		$counter = new ReportConditionCount(reader: $this->reader);

		$this->assertSame(['' => ['Quick' => 1]], $counter->labelCounts(scope: $scope, classifier: $classifier));
		$this->assertSame(['cases'], array_column($this->reads, 'schema'));
	}//end testARuleWithoutRelationPathsReadsNoRelatedObjects()
}//end class
