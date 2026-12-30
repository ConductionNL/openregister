<?php

/**
 * OpenRegister ReportJsonCache
 *
 * Keeps a json report render for a short while, so a dashboard widget that
 * reads the same template again does not count every section again.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The report cache for json renders: one entry per reader, template content and period.
 *
 * The key holds the signed-in user, so a render counted with one reader's rights
 * is never handed to another. It also holds the template's bound content, so an
 * edited template or other parameter values miss. Entries live CACHE_TTL seconds.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportJsonCache {
	/**
	 * Seconds a render is kept.
	 *
	 * @var int
	 */
	public const CACHE_TTL = 60;

	/**
	 * Distributed cache backend, null when none is available.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory   $cacheFactory Creates the distributed cache.
	 * @param IUserSession    $userSession  The signed-in reader, part of every key.
	 * @param LoggerInterface $logger       Logs an unavailable backend.
	 */
	public function __construct(
		ICacheFactory $cacheFactory,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		try {
			$this->cache = $cacheFactory->createDistributed('openregister_report_json');
		} catch (\Throwable $e) {
			$this->logger->warning('[ReportJsonCache] cache backend unavailable: ' . $e->getMessage());
		}
	}//end __construct()

	/**
	 * The key of a render: reader, bound template and period.
	 *
	 * @param array<string, mixed> $template The template with its parameter values bound.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return string
	 *
	 * @throws \JsonException When the template cannot be encoded.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function key(array $template, ReportPeriod $period): string {
		$reader = $this->userSession->getUser()?->getUID() ?? '';

		return hash('sha256', json_encode([$reader, $template, $period->from, $period->to, $period->fromMoment, $period->toMoment], JSON_THROW_ON_ERROR));
	}//end key()

	/**
	 * The kept render, or null when there is none.
	 *
	 * @param string $key The render's key.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function get(string $key): ?array {
		try {
			$blob = $this->cache?->get($key);
		} catch (\Throwable $e) {
			return null;
		}

		if (is_string($blob) === false) {
			return null;
		}

		$document = json_decode($blob, true);

		if (is_array($document) === false) {
			return null;
		}

		return $document;
	}//end get()

	/**
	 * Keep a render; a backend failure only costs the next read a recount.
	 *
	 * @param string               $key      The render's key.
	 * @param array<string, mixed> $document The json document.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function set(string $key, array $document): void {
		try {
			$this->cache?->set($key, json_encode($document, JSON_THROW_ON_ERROR), self::CACHE_TTL);
		} catch (\Throwable $e) {
			$this->logger->warning('[ReportJsonCache] could not keep a render: ' . $e->getMessage());
		}
	}//end set()
}//end class
