<?php

/**
 * KvkMockRegister — the companies of the seeded mock KvK register, in the
 * shape of a KvK search result row.
 *
 * The mock KvK register (`lib/Settings/kvk_register.json`, register `kvk`,
 * schemas `maatschappelijke-activiteit` and `vestiging`) holds flat company
 * objects. A demo or development instance that carries this register but no
 * real KvK source answers company lookups from it, so a consuming app's
 * company search works end to end without credentials. The row shape is the
 * one the real search returns, so the consumer's mapping runs unchanged.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads companies from the mock KvK register.
 *
 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
 */
class KvkMockRegister {

	/**
	 * The mock register's slug.
	 */
	public const REGISTER = 'kvk';

	/**
	 * The company schema's slug.
	 */
	public const SCHEMA = 'maatschappelijke-activiteit';

	/**
	 * The branch schema's slug.
	 */
	public const BRANCH_SCHEMA = 'vestiging';

	/**
	 * The register type a mock register is imported with.
	 */
	private const MOCK_TYPE = 'mock';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the mapper and the object service on first
	 *                                      use, so constructing the provider never builds them.
	 */
	public function __construct(
		private ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Whether this instance carries the register, imported as a mock register.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
	 */
	public function isInstalled(): bool {
		try {
			$register = $this->container->get(RegisterMapperInterface::class)->find(id: self::REGISTER, _rbac: false, _multitenancy: false);
		} catch (Throwable) {
			return false;
		}

		return $register->getType() === self::MOCK_TYPE;
	}//end isInstalled()

	/**
	 * The company with this KvK number, as a list of zero or one row.
	 *
	 * @param string $kvkNumber The KvK number.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
	 */
	public function byNumber(string $kvkNumber): array {
		$kvkNumber = trim($kvkNumber);
		if ($kvkNumber === '') {
			return [];
		}

		$rows = [];
		foreach ($this->companies(config: ['filters' => ['kvkNummer' => $kvkNumber], 'limit' => 1]) as $company) {
			if ((string)($company['kvkNummer'] ?? '') === $kvkNumber) {
				$rows[] = $this->row(company: $company);
			}
		}

		return $rows;
	}//end byNumber()

	/**
	 * The companies a free-text search finds, one page.
	 *
	 * @param string           $text  The text; empty lists every company.
	 * @param MockRegisterPage $asked The page size and the page asked for.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
	 */
	public function search(string $text, MockRegisterPage $asked): array {
		$limit  = max(1, min(100, $asked->limit));
		$config = ['filters' => [], 'limit' => $limit, 'offset' => (max(1, $asked->page) - 1) * $limit];
		if (trim($text) !== '') {
			$config['search'] = trim($text);
		}

		return array_map(fn (array $company): array => $this->row(company: $company), $this->companies(config: $config));
	}//end search()

	/**
	 * A mock company as a KvK search result row, with its main branch's address when known.
	 *
	 * @param array<string,mixed> $company The mock company's data.
	 *
	 * @return array<string,mixed>
	 */
	private function row(array $company): array {
		$row = [
			'kvkNummer' => (string)($company['kvkNummer'] ?? ''),
			'naam' => (string)($company['naam'] ?? ''),
			'type' => 'rechtspersoon',
			'actief' => 'Ja',
		];
		if (($company['actief'] ?? true) === false) {
			$row['actief'] = 'Nee';
		}

		foreach (['rechtsvorm', 'handelsnamen', 'totaalWerkzamePersonen', 'sbiActiviteiten', 'formeleRegistratiedatum'] as $field) {
			if (array_key_exists($field, $company) === true) {
				$row[$field] = $company[$field];
			}
		}

		return $this->withMainBranch(row: $row);
	}//end row()

	/**
	 * A search result row with its main branch's number and address added, when the company has one.
	 *
	 * @param array<string,mixed> $row The row, carrying its `kvkNummer`.
	 *
	 * @return array<string,mixed>
	 */
	private function withMainBranch(array $row): array {
		$branch = $this->mainBranch(kvkNumber: $row['kvkNummer']);
		if ($branch === null) {
			return $row;
		}

		$row['vestigingsnummer'] = (string)($branch['vestigingsnummer'] ?? '');
		$address = ($branch['adressen'][0] ?? null);
		if (is_array($address) === true) {
			$row['adres'] = ['binnenlandsAdres' => $address];
		}

		return $row;
	}//end withMainBranch()

	/**
	 * The main branch of a company, or null.
	 *
	 * @param string $kvkNumber The KvK number.
	 *
	 * @return array<string,mixed>|null
	 */
	private function mainBranch(string $kvkNumber): ?array {
		if ($kvkNumber === '') {
			return null;
		}

		foreach ($this->objects(schema: self::BRANCH_SCHEMA, config: ['filters' => ['kvkNummer' => $kvkNumber], 'limit' => 10]) as $branch) {
			if (self::isMainBranchOf(branch: $branch, kvkNumber: $kvkNumber) === true) {
				return $branch;
			}
		}

		return null;
	}//end mainBranch()

	/**
	 * Whether a branch is the main branch of the company with this KvK number.
	 *
	 * @param array<string,mixed> $branch    The branch.
	 * @param string              $kvkNumber The KvK number.
	 *
	 * @return bool
	 */
	private static function isMainBranchOf(array $branch, string $kvkNumber): bool {
		return (string)($branch['kvkNummer'] ?? '') === $kvkNumber && ($branch['indHoofdvestiging'] ?? '') === 'Ja';
	}//end isMainBranchOf()

	/**
	 * The company objects of a findAll configuration.
	 *
	 * @param array<string,mixed> $config The findAll configuration without register and schema.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function companies(array $config): array {
		return $this->objects(schema: self::SCHEMA, config: $config);
	}//end companies()

	/**
	 * The object data of one schema in the register.
	 *
	 * @param string              $schema The schema slug.
	 * @param array<string,mixed> $config The findAll configuration without register and schema.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function objects(string $schema, array $config): array {
		$config['filters'] = (($config['filters'] ?? []) + ['register' => self::REGISTER, 'schema' => $schema]);
		$found = $this->container->get(ObjectOperationsInterface::class)->findAll(config: $config, _rbac: false, _multitenancy: false);

		$objects = [];
		foreach (($found['results'] ?? $found) as $entity) {
			$data = $entity;
			if ($entity instanceof ObjectEntity === true) {
				$data = $entity->getObject();
			}

			if (is_array($data) === true) {
				$objects[] = $data;
			}
		}

		return $objects;
	}//end objects()
}//end class
