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
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SourceMapper;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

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
	 * @param RegisterMapper     $registers     Lists the registers the reader may read.
	 * @param SchemaMapper       $schemas       Lists the schemas the reader may read.
	 * @param SourceMapper       $sources       Lists the sources the reader may read.
	 * @param ConfigurationMapper $configurations Lists the configurations the reader may read.
	 * @param OrganisationMapper $organisations Lists the organisations the reader may read.
	 * @param WebhookLogMapper   $webhookLogs   Counts the webhook logs.
	 */
	public function __construct(
		private readonly RegisterMapper $registers,
		private readonly SchemaMapper $schemas,
		private readonly SourceMapper $sources,
		private readonly ConfigurationMapper $configurations,
		private readonly OrganisationMapper $organisations,
		private readonly WebhookLogMapper $webhookLogs,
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
			'source' => count($this->sources->findList(query: new ListQuery(limit: ListQuery::UNBOUNDED))),
			'configuration' => count($this->configurations->findAll()),
			'organisation' => count($this->organisations->findAll(limit: ListQuery::UNBOUNDED)),
			'webhookLog' => $this->webhookLogs->countAll(),
			default => throw new InvalidArgumentException(sprintf('Unknown entity kind: %s', $entity)),
		};
	}//end count()
}//end class
