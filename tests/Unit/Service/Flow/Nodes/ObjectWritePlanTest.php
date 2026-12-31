<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of ObjectWritePlan: policies read from the node config
 * (defaults, trimming, strict replace), output shaping, register and schema
 * labels (slug or id), delete records, save counts and the step report hand-off.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ObjectWritePlanTest extends TestCase {

	private function plan(array $config = [], ?string $registerSlug = 'zaken', ?string $schemaSlug = 'zaak'): ObjectWritePlan {
		$register = new Register();
		$register->setId(7);
		$register->setSlug($registerSlug);
		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug($schemaSlug);
		return new ObjectWritePlan($config, $this->createMock(IUser::class), $register, $schema);
	}//end plan()

	public function testPoliciesDefaultWhenTheConfigIsSilent(): void {
		$plan = $this->plan();
		$plan->readPolicies();
		$this->assertSame([], $plan->fields);
		$this->assertSame('omit', $plan->onMissing);
		$this->assertSame('overwrite', $plan->onConflict);
		$this->assertFalse($plan->replace);
		$this->assertSame('', $plan->skipWhen);
		$this->assertSame('', $plan->payloadFrom);
	}//end testPoliciesDefaultWhenTheConfigIsSilent()

	public function testPoliciesAreReadTrimmedAndStrict(): void {
		$plan = $this->plan([
			'fields' => ['title' => '{{ subject }}'],
			'onMissing' => 'fail',
			'onConflict' => 'fail',
			'replace' => true,
			'skipWhen' => '  item.done  ',
			'payloadFrom' => ' body ',
		]);
		$plan->readPolicies();
		$this->assertSame(['title' => '{{ subject }}'], $plan->fields);
		$this->assertSame(
			['fail', 'fail', true, 'item.done', 'body'],
			[$plan->onMissing, $plan->onConflict, $plan->replace, $plan->skipWhen, $plan->payloadFrom]
		);

		$loose = $this->plan(['replace' => 'true', 'onMissing' => 'FAIL', 'fields' => 'title']);
		$loose->readPolicies();
		$this->assertFalse($loose->replace);
		$this->assertSame('omit', $loose->onMissing);
		$this->assertSame(['title'], $loose->fields);
	}//end testPoliciesAreReadTrimmedAndStrict()

	public function testOutputIsTheWrittenObjectOrNestedUnderItsKey(): void {
		$incoming = ['id' => 1, 'result' => 'old'];
		$written = ['uuid' => 'u-1'];
		$this->assertSame($written, $this->plan()->shaped($incoming, $written));
		$this->assertSame($written, $this->plan(['output' => '  '])->shaped($incoming, $written));
		$this->assertSame(['id' => 1, 'result' => $written], $this->plan(['output' => ' result '])->shaped($incoming, $written));
		$this->assertSame(['id' => 1, 'result' => 'old', 'saved' => $written], $this->plan(['output' => 'saved'])->shaped($incoming, $written));
	}//end testOutputIsTheWrittenObjectOrNestedUnderItsKey()

	public function testLabelsAreTheSlugOrTheId(): void {
		$this->assertSame(['zaken', 'zaak'], [$this->plan()->registerLabel(), $this->plan()->schemaLabel()]);
		$bare = $this->plan([], null, '');
		$this->assertSame(['7', '12'], [$bare->registerLabel(), $bare->schemaLabel()]);
		$this->assertSame(
			['uuid' => 'u-9', 'register' => '7', 'schema' => '12', 'deleted' => false],
			$bare->deleteRecord('u-9', false)
		);
		$this->assertSame(
			['uuid' => 'u-9', 'register' => 'zaken', 'schema' => 'zaak', 'deleted' => true],
			$this->plan()->deleteRecord('u-9', true)
		);
	}//end testLabelsAreTheSlugOrTheId()

	public function testSavesCountAsCreatedOrUpdated(): void {
		$plan = $this->plan();
		$plan->countSave(false);
		$plan->countSave(true);
		$plan->countSave(false);
		$plan->counts['deleted'] = 4;

		$this->assertSame(3, $plan->writes);
		$this->assertSame(
			['created' => ['count' => 2], 'updated' => ['count' => 1], 'deleted' => ['count' => 4]],
			$plan->itemCounts()
		);
	}//end testSavesCountAsCreatedOrUpdated()

	public function testTheReportGoesToTheStepReportWhenOneIsInTheContext(): void {
		$plan = $this->plan();
		$plan->report(['written' => 1]);

		$report = new FlowStepReport();
		$plan->context = [FlowStepReport::CONTEXT_KEY => $report];
		$plan->report(['written' => 2]);
		$this->assertSame(['write' => ['written' => 2]], $report->take());

		$plan->context = [FlowStepReport::CONTEXT_KEY => ['write' => 'not a report']];
		$plan->report(['written' => 3]);
		$this->assertSame([FlowStepReport::CONTEXT_KEY => ['write' => 'not a report']], $plan->context);
	}//end testTheReportGoesToTheStepReportWhenOneIsInTheContext()
}//end class
