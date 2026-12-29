<?php

/**
 * ConfigurationSeedService — a working default configuration, as a draft set.
 *
 * REQ-CAD-006, second scenario: an administrator on a fresh instance runs the
 * seed and gets the defaults as a draft set, ready to review and deploy. Until
 * now the only seeding OpenRegister did happened at repair time, which means it
 * happened to an administrator rather than by one, and it wrote live values
 * nobody had looked at.
 *
 * **Where the defaults come from, and why not from a table here.** Every
 * settings getter already answers its domain's default when the key is absent:
 * `getRbacSettingsOnly()` on a fresh instance IS the working default for rbac.
 * So the seed reads the getters and drafts what they answer. A table of
 * defaults in this file would be a second set that drifts the first time
 * somebody changes a handler, and the drift would be invisible: both numbers
 * would look plausible.
 *
 * **It never overwrites a key the instance already holds.** An administrator
 * running the seed on a configured instance is asking for the gaps to be
 * filled, not for their choices to be replaced by ours. A key app config
 * already holds is reported as skipped, by name, so the answer says what it
 * did rather than only what it changed.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/settings-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ConfigurationDeployment;

use OCA\OpenRegister\Db\ConfigurationDraftSet;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use Throwable;

/**
 * Seed the working defaults into a draft set an administrator reviews.
 */
class ConfigurationSeedService {

	/**
	 * Which getter answers each domain's working default, and under which key
	 * of its answer the value sits.
	 *
	 * The getter is named rather than the default itself, so the seed and the
	 * settings screen can never disagree about what a default is.
	 *
	 * A null section means the getter answers the blob directly. Three of the
	 * eight wrap their answer and five do not, which is a difference worth
	 * writing down rather than rediscovering: reading `['retention']` off a
	 * getter that answers the retention blob itself would seed null.
	 *
	 * @var array<string, array{0: string, 1: string|null}>
	 */
	private const DEFAULT_SOURCES = [
		'rbac' => ['getRbacSettingsOnly', 'rbac'],
		'multitenancy' => ['getMultitenancySettingsOnly', 'multitenancy'],
		'organisation' => ['getOrganisationSettingsOnly', 'organisation'],
		'retention' => ['getRetentionSettingsOnly', null],
		'archival' => ['getArchivalSettingsOnly', null],
		'objectManagement' => ['getObjectSettingsOnly', null],
		'fileManagement' => ['getFileSettingsOnly', null],
		'llm' => ['getLLMSettingsOnly', null],
	];

	/**
	 * An outcome for a key that was drafted.
	 */
	private const SEEDED = SeedEntryStager::SEEDED;

	/**
	 * An outcome for a key that was left alone.
	 */
	private const SKIPPED = SeedEntryStager::SKIPPED;

	/**
	 * Turns seed entries into addresses, checks them against the live values and drafts them.
	 *
	 * @var SeedEntryStager
	 */
	private readonly SeedEntryStager $entries;

	/**
	 * Constructor.
	 *
	 * @param ConfigurationDraftsInterface $drafts   The draft half of the lifecycle.
	 * @param ConfigurationValueStore      $store    The live values.
	 * @param AppSettingsInterface         $settings The settings facade, read for its defaults.
	 * @param SeedActionProviderRegistry|null $providers The leaf apps' seed providers; none without it.
	 */
	public function __construct(
		private readonly ConfigurationDraftsInterface $drafts,
		ConfigurationValueStore $store,
		private readonly AppSettingsInterface $settings,
		private readonly ?SeedActionProviderRegistry $providers=null
	) {
		$this->entries = new SeedEntryStager(drafts: $drafts, store: $store);
	}//end __construct()

	/**
	 * Seed the working defaults as a draft set.
	 *
	 * @param string|null $name The name for the set, when the caller has one.
	 *
	 * @return array<string, mixed> The set, what was drafted, and what was skipped.
	 *
	 * @throws DeploymentRefusedException When the set cannot be opened.
	 *
	 * @spec openspec/specs/settings-management/spec.md
	 */
	public function seed(?string $name = null): array {
		$set = $this->drafts->openSet(
			name: ($name ?? sprintf('working defaults seeded on %s', date('Y-m-d'))),
			description: 'the defaults this instance would run with, staged for review'
		);

		$outcomes = [];
		foreach (array_keys(self::DEFAULT_SOURCES) as $configKey) {
			$outcomes[] = $this->stageDefault(set: $set, configKey: $configKey);
		}

		return $this->answerOf(set: $set, outcomes: $outcomes);

	}//end seed()

	/**
	 * Stage one domain's working default, unless the instance sets it or no default answers.
	 *
	 * @param ConfigurationDraftSet $set       The set being filled.
	 * @param string                $configKey The domain's key, one of DEFAULT_SOURCES.
	 *
	 * @return array{0: string, 1: array<string, mixed>} Whether it was seeded or skipped, and its row.
	 */
	private function stageDefault(ConfigurationDraftSet $set, string $configKey): array {
		$target = $this->entries->instanceTarget(set: $set, configKey: $configKey);
		if ($this->entries->isSet(address: $target->address) === true) {
			return self::skipped(key: $configKey, reason: 'this instance already sets it');
		}

		[$getter, $section] = self::DEFAULT_SOURCES[$configKey];
		$value = $this->defaultFor(getter: $getter, section: $section);
		if ($value === null) {
			return self::skipped(key: $configKey, reason: 'the settings screen answers no default for it');
		}

		$this->drafts->draftValue(target: $target, value: $value);

		return [self::SEEDED, ['key' => $configKey, 'value' => $value]];
	}//end stageDefault()

	/**
	 * Stage a leaf app's seed as a draft set: the values its repair seeder
	 * would write, each value the instance already sets skipped and named.
	 *
	 * @param string      $providerId The provider (normally the app id).
	 * @param string|null $name       The set's name; a dated one when null.
	 *
	 * @return array{set: array<string, mixed>, seeded: list<array<string, mixed>>, skipped: list<array<string, mixed>>, message: string}
	 *
	 * @throws DeploymentRefusedException 404 when no installed app offers that provider.
	 *
	 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#task-5.1
	 */
	public function seedFrom(string $providerId, ?string $name=null): array {
		$provider = $this->providerOf(providerId: $providerId);
		$set      = $this->drafts->openSet(
			name: ($name ?? sprintf('%s seeded on %s', $provider->getLabel(), date('Y-m-d'))),
			description: sprintf('what %s would write at install, staged for review', $provider->getLabel())
		);

		$outcomes = [];
		foreach ($provider->seedEntries() as $entry) {
			$outcomes[] = $this->entries->stage(set: $set, entry: $entry);
		}

		return $this->answerOf(set: $set, outcomes: $outcomes);
	}//end seedFrom()

	/**
	 * The installed provider with this id.
	 *
	 * @param string $providerId The provider (normally the app id).
	 *
	 * @return SeedActionProviderInterface The provider.
	 *
	 * @throws DeploymentRefusedException 404 when no installed app offers it.
	 */
	private function providerOf(string $providerId): SeedActionProviderInterface {
		$provider = $this->providers?->get(id: $providerId);
		if ($provider === null) {
			throw new DeploymentRefusedException(
				reason: DeploymentRefusedException::REASON_UNKNOWN,
				message: sprintf('No installed app offers the seed "%s".', $providerId),
				statusCode: 404
			);
		}

		return $provider;
	}//end providerOf()

	/**
	 * A skipped outcome.
	 *
	 * @param string $key    The key that was left alone.
	 * @param string $reason Why.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The outcome.
	 */
	private static function skipped(string $key, string $reason): array {
		return [self::SKIPPED, ['key' => $key, 'reason' => $reason]];
	}//end skipped()

	/**
	 * The working default for one domain, read from the settings facade.
	 *
	 * A getter that throws is a domain this instance cannot answer for, which
	 * is a reason to skip it and say so, never a reason to fail the whole seed
	 * and leave an administrator with a half-filled set.
	 *
	 * @param string      $getter  The facade method answering the domain.
	 * @param string|null $section The key of its answer holding the value, when it wraps.
	 *
	 * @return array<string, mixed>|null The default, or null when there is none.
	 *
	 * @spec openspec/specs/settings-management/spec.md
	 */
	private function defaultFor(string $getter, string|null $section): array|null {
		try {
			$answer = $this->settings->{$getter}();
		} catch (Throwable $exception) {
			return null;
		}

		$value = match ($section) {
			null => $answer,
			default => ($answer[$section] ?? null),
		};
		if (is_array($value) === false || $value === []) {
			return null;
		}

		return $value;

	}//end defaultFor()

	/**
	 * What the seed did, in the shape the screen and the API both read.
	 *
	 * @param ConfigurationDraftSet            $set     The set that was opened.
	 * @param array<int, array<string, mixed>> $seeded  What was drafted.
	 * @param array<int, array<string, mixed>> $skipped What was left alone.
	 *
	 * @return array<string, mixed> The answer.
	 *
	 * @spec openspec/specs/settings-management/spec.md
	 */
	private function answer(ConfigurationDraftSet $set, array $seeded, array $skipped): array {
		return [
			'set' => $set->jsonSerialize(),
			'seeded' => $seeded,
			'skipped' => $skipped,
			'message' => self::messageFor(seeded: count($seeded)),
		];

	}//end answer()

	/**
	 * The answer from the outcomes, seeded and skipped each in the order they came.
	 *
	 * @param ConfigurationDraftSet                            $set      The set that was opened.
	 * @param list<array{0: string, 1: array<string, mixed>}> $outcomes What happened to each key.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function answerOf(ConfigurationDraftSet $set, array $outcomes): array {
		$rows = [self::SEEDED => [], self::SKIPPED => []];
		foreach ($outcomes as [$kind, $row]) {
			$rows[$kind][] = $row;
		}

		return $this->answer(set: $set, seeded: $rows[self::SEEDED], skipped: $rows[self::SKIPPED]);
	}//end answerOf()

	/**
	 * What to tell the administrator about how many defaults were staged.
	 *
	 * @param int $seeded How many were staged.
	 *
	 * @return string The message.
	 */
	private static function messageFor(int $seeded): string {
		if ($seeded === 0) {
			return 'this instance already sets every default, so nothing was staged';
		}

		return sprintf(
			'%d default%s staged as drafts. Review the set and deploy it to make them live.',
			$seeded,
			match ($seeded) {
				1 => '',
				default => 's',
			}
		);
	}//end messageFor()
}//end class
