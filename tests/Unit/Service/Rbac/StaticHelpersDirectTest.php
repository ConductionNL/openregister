<?php

/**
 * Direct tests for four static public helpers no unit test called by name: DepartmentMatrixPersonValues::collect,
 * SecuritySettingAnnouncer::render, PersonalStateMigrator::manifest and FormBodyValidator::manifestFor.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Audit\SecuritySettingAnnouncer;
use OCA\OpenRegister\Service\Form\FormBodyValidator;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixPersonValues;
use OCA\OpenRegister\Service\Rbac\MemberOfLookup;
use OCA\OpenRegister\Service\Rbac\PersonMatch;
use OCA\OpenRegister\Service\Rbac\PersonValueQuery;
use OCA\OpenRegister\Service\UserMigration\PersonalStateMigrator;
use PHPUnit\Framework\TestCase;
use stdClass;

final class StaticHelpersDirectTest extends TestCase {

	public function testCollectTakesTheValuesOfOnlyThePersonsThatAreTheUser(): void {
		$entity = new ObjectEntity();
		$entity->setObject(['uid' => 'ines', 'department' => ['vth', 'bouw']]);

		$values = DepartmentMatrixPersonValues::collect(
			[
				['uid' => 'ines', 'department' => 'vth'],
				$entity,
				['uid' => 'piet', 'department' => 'financien'],
				['uid' => 'ines', 'department' => ['', ['nested'], 7]],
				'not a person',
				['department' => 'nobody'],
			],
			new PersonValueQuery(property: 'department', who: new PersonMatch(field: 'uid', userId: 'ines'))
		);

		$this->assertSame(['vth', 'bouw', '7'], $values);
	}

	public function testCollectForReadsThePropertyAndMatchOfTheLookup(): void {
		$lookup = new MemberOfLookup(spec: ['property' => 'team', 'match' => 'login'], userId: 'ines');

		$values = DepartmentMatrixPersonValues::collectFor(
			persons: [['login' => 'ines', 'team' => 'vth', 'uid' => 'piet'], ['login' => 'piet', 'team' => 'bouw']],
			lookup: $lookup
		);

		$this->assertSame(['vth'], $values);
	}

	public function testCollectWithoutAMatchingPersonIsEmpty(): void {
		$this->assertSame([], DepartmentMatrixPersonValues::collect([['uid' => 'piet', 'department' => 'x']], new PersonValueQuery(property: 'department', who: new PersonMatch(field: 'uid', userId: 'ines'))));
		$this->assertSame([], DepartmentMatrixPersonValues::collect([['uid' => 'ines']], new PersonValueQuery(property: 'department', who: new PersonMatch(field: 'uid', userId: 'ines'))), 'no values held');
	}

	public function testRenderShowsASettingValueAsText(): void {
		$this->assertSame('on', SecuritySettingAnnouncer::render(true));
		$this->assertSame('off', SecuritySettingAnnouncer::render(false));
		$this->assertSame('', SecuritySettingAnnouncer::render(null));
		$this->assertSame('30', SecuritySettingAnnouncer::render(30));
		$this->assertSame('strict', SecuritySettingAnnouncer::render('strict'));
		$this->assertSame('["a","b"]', SecuritySettingAnnouncer::render(['a', 'b']));
	}

	public function testTheMigrationManifestCountsWhatItContainsAndSaysWhatItLeavesOut(): void {
		$manifest = PersonalStateMigrator::manifest(
			['views' => 3, 'watches' => 2, 'feedTokens' => 1, 'notes' => 4, 'timelineEntries' => 5, 'recents' => 6, 'notificationPreferences' => 7]
		);

		$this->assertSame(
			['views' => 3, 'watches' => 2, 'feedTokens' => 1, 'notes' => 4, 'timelineEntries' => 5, 'recents' => 6, 'notificationPreferences' => 7],
			$manifest['contains']
		);
		$this->assertFalse($manifest['objectsIncluded']);
		$this->assertFalse($manifest['secretsIncluded']);
		$this->assertCount(8, $manifest['notes']);
		$this->assertStringStartsWith('Objects are not exported', $manifest['notes'][0]);

		$this->assertSame(0, PersonalStateMigrator::manifest(['views' => 1, 'watches' => 1])['contains']['notificationPreferences']);
	}

	public function testAFormConfigIsWrappedAsTheOnePageOfAManifest(): void {
		$manifest = FormBodyValidator::manifestFor(['steps' => [['id' => 'one']]], 'https://x.test/manifest.json');

		$this->assertSame('https://x.test/manifest.json', $manifest->{'$schema'});
		$this->assertSame('2.0.0', $manifest->version);
		$this->assertSame([], $manifest->menu);
		$this->assertSame('form', $manifest->pages[0]->type);
		$this->assertSame('one', $manifest->pages[0]->config->steps[0]->id);
	}

	public function testAnEmptyFormConfigStaysAnObject(): void {
		$this->assertInstanceOf(stdClass::class, FormBodyValidator::manifestFor([], 's')->pages[0]->config);
		$this->assertInstanceOf(stdClass::class, FormBodyValidator::manifestFor(new stdClass(), 's')->pages[0]->config);
	}
}
