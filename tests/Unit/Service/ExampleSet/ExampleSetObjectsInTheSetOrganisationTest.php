<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Service\OrganisationContext;

/**
 * An install writes a set's new objects for the organisation whose slug is the set's id; an instance without one
 * writes them as before (decision 25 Nov 2026).
 *
 * @spec openspec/changes/example-set-objects-in-the-set-organisation/specs/example-sets/spec.md#requirement-a-sets-objects-belong-to-the-organisation-named-after-the-set
 */
class ExampleSetObjectsInTheSetOrganisationTest extends ExampleSetTestCase {
	/**
	 * The cast and a case schema to write to.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store->offer(register: 'cases', schema: 'case');
		$this->app(app: 'openregister', fragment: $this->castFile());
	}//end setUp()

	/**
	 * One app declaring one case.
	 *
	 * @return void
	 */
	private function oneCase(): void {
		$this->app(app: 'alpha', fragment: [
			'objects' => [['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Zaak']]],
		]);
	}//end oneCase()

	/**
	 * The set `demo` writes its case for the organisation with slug `demo`.
	 *
	 * @return void
	 */
	public function testANewObjectIsWrittenForTheOrganisationNamedAfterTheSet(): void {
		$home = new Organisation();
		$home->setUuid('org-demo');
		$home->setName('Gemeente Demo');
		$home->setSlug('demo');
		$this->organisations['org-demo'] = $home;
		$this->oneCase();

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue(condition: $report['ok'], message: (string) json_encode($report));
		$this->assertSame(expected: ['org-demo'], actual: $this->store->createdFor);
		$this->assertNull(actual: OrganisationContext::current(), message: 'the context does not outlive the write');
	}//end testANewObjectIsWrittenForTheOrganisationNamedAfterTheSet()

	/**
	 * Without such an organisation the case is written for none, as before.
	 *
	 * @return void
	 */
	public function testWithoutThatOrganisationTheObjectIsWrittenAsBefore(): void {
		$this->oneCase();

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue(condition: $report['ok'], message: (string) json_encode($report));
		$this->assertSame(expected: [null], actual: $this->store->createdFor);
	}//end testWithoutThatOrganisationTheObjectIsWrittenAsBefore()
}//end class
