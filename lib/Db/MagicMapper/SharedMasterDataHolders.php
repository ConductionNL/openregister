<?php

/**
 * OpenRegister Shared Master Data Holders
 *
 * Widens a caller's organisations by the holders of shared master data in the
 * register+schema pair being read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\DeclaredPair;
use OCA\OpenRegister\Service\SharedMasterDataServiceInterface;
use OCA\OpenRegister\Service\TenancyCollaborators;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The shared master data holders of MagicOrganizationHandler's organisation scope.
 *
 * Fails to no holders: a resolver that cannot answer costs a consumer its
 * shared rows, never hands anybody a row nobody declared them a consumer of.
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
 */
final class SharedMasterDataHolders {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the shared master data resolver lazily.
	 * @param LoggerInterface    $logger    Logs a resolver that is unavailable.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The caller's organisations widened by the shared master data holders of the table.
	 *
	 * @param array<int, string>     $orgUuids The caller's organisation and its parents.
	 * @param OrganisationScopeTable $table    The table being read.
	 *
	 * @return array<int, string> The organisation UUIDs, without duplicates.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	public function widen(array $orgUuids, OrganisationScopeTable $table): array {
		$sharedHolders = $this->holders(table: $table, consumerOrgUuids: $orgUuids);

		return array_values(array_unique(array_merge($orgUuids, $sharedHolders)));
	}//end widen()

	/**
	 * The holder organisations whose rows in ONE register+schema pair the caller may read.
	 *
	 * Resolved lazily through the container, the same way this class already
	 * reaches OrganisationService, and failing to an empty list: a resolver
	 * that cannot answer must cost a consumer its shared rows, never hand
	 * anybody a row nobody declared them a consumer of.
	 *
	 * @param OrganisationScopeTable $table            The register+schema pair being read.
	 * @param array<int, string>     $consumerOrgUuids The caller's organisation and its parents.
	 *
	 * @return array<int, string> The holder UUIDs to widen by.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	private function holders(OrganisationScopeTable $table, array $consumerOrgUuids): array {
		if ($table->isNamed() === false) {
			return [];
		}

		$resolver = $this->resolver();
		if ($resolver === null) {
			return [];
		}

		return $resolver->holdersForResource(
			pair: new DeclaredPair(registerId: $table->registerId, schemaId: $table->schemaId),
			consumerOrgUuids: $consumerOrgUuids
		);

	}//end holders()

	/**
	 * The shared master data resolver, or null when the container cannot hand one out.
	 *
	 * @return SharedMasterDataServiceInterface|null The resolver.
	 */
	private function resolver(): ?SharedMasterDataServiceInterface {
		try {
			$resolver = TenancyCollaborators::sharedMasterDataFrom(container: $this->container);
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[MagicOrganizationHandler] Shared master data resolver unavailable',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}

		if (($resolver instanceof SharedMasterDataServiceInterface) === false) {
			return null;
		}

		return $resolver;
	}//end resolver()
}//end class
