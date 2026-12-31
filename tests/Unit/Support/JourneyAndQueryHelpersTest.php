<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for static helpers no test called by name:
 * JourneyRunResume::answersFrom (an unmapped write keeps the answers and
 * drops id, uuid and _/@ keys; a mapped write takes declared fields only),
 * JourneyRepeatingCommit::anyRepeats, OpenConnectorHttpProvider::declaredQuery
 * (only declared names, filters before the query, empty values dropped),
 * Routes::publicPageRoute and AdoptLeafOrganisationsCommand::toCandidate.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\Routes;
use OCA\OpenRegister\Command\AdoptLeafOrganisationsCommand;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Form\FormSubmitServiceInterface;
use OCA\OpenRegister\Service\Form\JourneyRepeatingCommit;
use OCA\OpenRegister\Service\Form\JourneyRunResume;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyRunService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyRepeatingCommit::class)]
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider::class)]
#[CoversClass(\OCA\OpenRegister\AppHost\Routes::class)]
#[CoversClass(\OCA\OpenRegister\Command\AdoptLeafOrganisationsCommand::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyItemStamps::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyRunResume::class)]
final class JourneyAndQueryHelpersTest extends TestCase {

	public function testAnUnmappedWriteKeepsTheAnswersOnly(): void {
		$data = ['id' => 1, 'uuid' => 'u', '_meta' => 1, '@self' => [], 'name' => 'Sanne', 'email' => 's@example.org', 7 => 'seven', 'idea' => 'x'];

		$this->assertSame(
			['name' => 'Sanne', 'email' => 's@example.org', 7 => 'seven', 'idea' => 'x'],
			JourneyRunResume::answersFrom([], $data)
		);
		$this->assertSame(['name' => 'Sanne'], JourneyRunResume::answersFrom(['mapping' => 'not a mapping'], ['name' => 'Sanne', 'id' => 1]));
	}

	public function testAMappedWriteTakesTheDeclaredFields(): void {
		$write = [
			'mapping' => [
				'fields' => [
					['field' => 'fullName', 'property' => 'name'],
					['field' => 'contact', 'property' => 'email'],
					['field' => 'absent', 'property' => 'phone'],
					['field' => '', 'property' => 'name'],
					['field' => 'noProperty'],
					'not a field',
					['field' => 'internal', 'property' => '_meta'],
				],
			],
		];
		$data = ['name' => 'Sanne', 'email' => null, '_meta' => 'kept when mapped', 'other' => 'dropped'];

		$this->assertSame(
			['fullName' => 'Sanne', 'contact' => null, 'internal' => 'kept when mapped'],
			JourneyRunResume::answersFrom($write, $data)
		);
		$this->assertSame([], JourneyRunResume::answersFrom(['mapping' => []], $data));
	}

	public function testAnyRepeatsNeedsANonBlankForEach(): void {
		$commit = new JourneyRepeatingCommit(
			submits: $this->createMock(FormSubmitServiceInterface::class),
			objects: $this->createMock(ObjectOperationsInterface::class),
			l10n: $this->createMock(IL10N::class)
		);
		$this->assertTrue($commit->anyRepeats([['schema' => 'a'], ['forEach' => 'children']]));
		$this->assertFalse($commit->anyRepeats([]));
		$this->assertFalse($commit->anyRepeats([['forEach' => '  '], ['forEach' => ''], ['forEach' => ['children']], ['schema' => 'a']]));
	}

	public function testDeclaredQueryPassesOnlyDeclaredNonEmptyScalars(): void {
		$config = ['query' => ['zaaktype', 'status', 'page', 'flag', 'list', 'missing', 3]];
		$query = [
			'filters' => ['zaaktype' => 'ZT1', 'status' => '', 'secret' => 'x'],
			'zaaktype' => 'ignored, filters win',
			'status' => 'open',
			'page' => 2,
			'flag' => true,
			'list' => ['a'],
			'secret' => 'y',
		];

		$this->assertSame(
			['zaaktype' => 'ZT1', 'page' => '2', 'flag' => '1'],
			OpenConnectorHttpProvider::declaredQuery($config, $query)
		);
		$this->assertSame([], OpenConnectorHttpProvider::declaredQuery([], $query));
		$this->assertSame(['status' => 'open'], OpenConnectorHttpProvider::declaredQuery(['query' => ['status']], ['status' => 'open']));
		$this->assertSame([], OpenConnectorHttpProvider::declaredQuery(['query' => ['flag']], ['flag' => false]));
	}

	public function testPublicPageRouteCatchesEveryPathBelowPublic(): void {
		$route = Routes::publicPageRoute();

		$this->assertSame('dashboard#publicPage', $route['name']);
		$this->assertSame('/public/{path}', $route['url']);
		$this->assertSame('GET', $route['verb']);
		$this->assertSame(1, preg_match('#^'.$route['requirements']['path'].'$#', 'a/b/c'));
		$this->assertSame(['path' => ''], $route['defaults']);
	}

	public function testToCandidateNamesTheIdentifiersAnAdoptionReads(): void {
		$organisation = new Organisation();
		$organisation->setId(12);
		$organisation->setUuid('org-uuid');
		$organisation->setOin('00000001234567890000');
		$organisation->setKvk('12345678');
		$organisation->setMergedInto('other-uuid');

		$this->assertSame(
			['id' => 12, 'uuid' => 'org-uuid', 'oin' => '00000001234567890000', 'rsin' => null, 'kvk' => '12345678', 'mergedInto' => 'other-uuid'],
			AdoptLeafOrganisationsCommand::toCandidate($organisation)
		);
	}
}
