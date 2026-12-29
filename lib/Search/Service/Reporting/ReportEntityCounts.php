<?php

/**
 * Counts one report section over OpenRegister's own entities, as the reader may read them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-entity-counts-source/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Search\ConfigurationCountInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\WebhookLogStatisticsInterface;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Answers a `total` section whose data source is `entities`: the number of registers, schemas,
 * sources, configurations, organisations or webhook logs. Each mapper limits the list to what
 * the reader may read, so the count never exceeds it.
 *
 * @spec openspec/changes/report-entity-counts-source/specs/rapportage-bi-export/spec.md
 */
class ReportEntityCounts {
	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface       $registers      Lists the registers the reader may read.
	 * @param SchemaMapperInterface         $schemas        Lists the schemas the reader may read.
	 * @param ConnectedSourcesInterface     $sources        Lists the sources the reader may read.
	 * @param ConfigurationCountInterface   $configurations Counts the configurations the reader may read.
	 * @param OrganisationMapperInterface   $organisations  Lists the organisations the reader may read.
	 * @param WebhookLogStatisticsInterface $webhookLogs    Counts the webhook logs, for administrators only.
	 * @param IUserSession                  $userSession    Names the reader.
	 * @param IGroupManager                 $groups         Tells whether the reader is an administrator.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly ConnectedSourcesInterface $sources,
		private readonly ConfigurationCountInterface $configurations,
		private readonly OrganisationMapperInterface $organisations,
		private readonly WebhookLogStatisticsInterface $webhookLogs,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The section's data: one group holding the count.
	 *
	 * @param ReportSectionRun $run The section and its source.
	 *
	 * @return array{groups: array<int, array{key: string, value: int}>}
	 *
	 * @throws InvalidArgumentException When the section is not a total.
	 *
	 * @spec openspec/changes/report-entity-counts-source/specs/rapportage-bi-export/spec.md
	 */
	public function data(ReportSectionRun $run): array {
		if ($run->type() !== 'total') {
			throw new InvalidArgumentException('An `entities` section MUST be a total.');
		}

		return ['groups' => [['key' => (string)($run->section['title'] ?? 'Total'), 'value' => $this->count(entity: $run->source->entity)]]];
	}//end data()

	/**
	 * How many entities of a kind the reader may read.
	 *
	 * @param string $entity One of ReportSectionSource::ENTITIES.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException When the kind is unknown.
	 */
	private function count(string $entity): int {
		return match ($entity) {
			'register' => count($this->registers->findAll()),
			'schema' => count($this->schemas->findAll()),
			'source' => count($this->sources->connectedSources(query: new ListQuery(limit: ListQuery::UNBOUNDED))),
			'configuration' => $this->configurations->countReadable(),
			'organisation' => count($this->organisations->findByUserId($this->userId())),
			'webhookLog' => $this->adminOnlyWebhookLogs(),
			default => throw new InvalidArgumentException(sprintf('Unknown entity kind: %s', $entity)),
		};
	}//end count()

	/**
	 * The reader's uid, empty when nobody is signed in.
	 *
	 * @return string
	 */
	private function userId(): string {
		return (string)$this->userSession->getUser()?->getUID();
	}//end userId()

	/**
	 * The webhook log count, which only an administrator may read.
	 *
	 * @return int
	 *
	 * @throws NotAuthorizedException When the reader is not an administrator.
	 */
	private function adminOnlyWebhookLogs(): int {
		$uid = $this->userId();
		if ($uid === '' || $this->groups->isAdmin($uid) === false) {
			throw new NotAuthorizedException(message: 'Only an administrator may count webhook logs.');
		}

		return $this->webhookLogs->getStatistics(webhookId: 0)['total'];
	}//end adminOnlyWebhookLogs()
}//end class
