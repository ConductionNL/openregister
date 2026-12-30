<?php

/**
 * Direct tests for four entity predicates no test named: Webhook::deliversPerTarget(),
 * FlowRun::hasDeletedSubjectSnapshot(), Organisation::isMerged() and Schema::isFederatable().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and Entity __call use positional args.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Webhook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Webhook::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[CoversClass(\OCA\OpenRegister\Db\Organisation::class)]
#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
final class EntityPredicatesDirectTest extends TestCase {

	/**
	 * Only a literal true per-target flag delivers per target.
	 *
	 * @param array|null $configuration The webhook configuration.
	 * @param bool       $expected      Whether it delivers per target.
	 *
	 * @return void
	 */
	#[DataProvider('webhookConfigurations')]
	public function testAWebhookDeliversPerTargetOnlyOnALiteralTrue(?array $configuration, bool $expected): void {
		$webhook = new Webhook();
		$webhook->setConfigurationArray($configuration);

		$this->assertSame($expected, $webhook->deliversPerTarget());
	}

	/**
	 * @return array<string, array{0: array|null, 1: bool}>
	 */
	public static function webhookConfigurations(): array {
		return [
			'true'          => [['perTargetDelivery' => true], true],
			'true + others' => [['payloadAsIs' => false, 'perTargetDelivery' => true], true],
			'false'         => [['perTargetDelivery' => false], false],
			'string true'   => [['perTargetDelivery' => 'true'], false],
			'one'           => [['perTargetDelivery' => 1], false],
			'absent'        => [['payloadAsIs' => true], false],
			'empty'         => [[], false],
			'null'          => [null, false],
		];
	}

	/**
	 * A fresh webhook has no configuration and does not deliver per target.
	 *
	 * @return void
	 */
	public function testAFreshWebhookDoesNotDeliverPerTarget(): void {
		$this->assertFalse((new Webhook())->deliversPerTarget());
	}

	/**
	 * Only a run started by object.deleted whose context holds a payload carries the deleted subject.
	 *
	 * @param string|null $trigger The run trigger.
	 * @param array|null  $context The run context.
	 * @param bool        $expected Whether it carries the snapshot.
	 *
	 * @return void
	 */
	#[DataProvider('flowRuns')]
	public function testOnlyADeletedTriggerWithAPayloadCarriesTheSnapshot(?string $trigger, ?array $context, bool $expected): void {
		$run = new FlowRun();
		$run->setTrigger($trigger);
		$run->setContext($context);

		$this->assertSame($expected, $run->hasDeletedSubjectSnapshot());
	}

	/**
	 * @return array<string, array{0: string|null, 1: array|null, 2: bool}>
	 */
	public static function flowRuns(): array {
		return [
			'deleted with payload'      => ['object.deleted', ['payload' => ['title' => 'x']], true],
			'deleted with null payload' => ['object.deleted', ['payload' => null], true],
			'deleted, no payload'       => ['object.deleted', ['object' => 'u-1'], false],
			'deleted, no context'       => ['object.deleted', null, false],
			'updated with payload'      => ['object.updated', ['payload' => ['title' => 'x']], false],
			'no trigger'                => [null, ['payload' => []], false],
			'case differs'              => ['Object.Deleted', ['payload' => []], false],
		];
	}

	/**
	 * An organisation is merged once it names the organisation it went into.
	 *
	 * @return void
	 */
	public function testAnOrganisationIsMergedOnceItNamesItsSuccessor(): void {
		$organisation = new Organisation();
		$this->assertFalse($organisation->isMerged());

		$organisation->setMergedInto('');
		$this->assertFalse($organisation->isMerged());

		$organisation->setMergedInto('org-2');
		$this->assertTrue($organisation->isMerged());

		$organisation->setMergedInto(null);
		$this->assertFalse($organisation->isMerged());
	}

	/**
	 * Only a literal true federatable flag makes a schema federatable.
	 *
	 * @return void
	 */
	public function testASchemaIsFederatableOnlyOnALiteralTrue(): void {
		$schema = new Schema();
		$this->assertFalse($schema->isFederatable());

		$schema->setConfiguration(['federatable' => true]);
		$this->assertTrue($schema->isFederatable());

		foreach ([false, 'true', 1, null] as $value) {
			$schema->setConfiguration(['federatable' => $value]);
			$this->assertFalse($schema->isFederatable(), var_export($value, true));
		}

		$schema->setConfiguration([]);
		$this->assertFalse($schema->isFederatable());
	}
}//end class
