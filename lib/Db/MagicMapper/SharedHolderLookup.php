<?php

/**
 * The holder organisations whose shared master data a caller may read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\DeclaredPair;
use OCA\OpenRegister\Service\SharedMasterDataServiceInterface;
use OCA\OpenRegister\Service\TenancyCollaborators;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Looks up the holder organisations of one register+schema pair for a consumer.
 *
 * The resolver is reached lazily through the container and the lookup fails to an
 * empty list: a resolver that cannot answer costs a consumer its shared rows, and
 * never hands anybody a row nobody declared them a consumer of.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
 */
final class SharedHolderLookup {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Container the resolver is taken from
	 * @param LoggerInterface    $logger    Logger
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The holder organisations whose rows in the pair the consumer may read.
	 *
	 * @param OrganisationScopeTable $table            The register+schema pair being read.
	 * @param array<int, string>     $consumerOrgUuids The caller's organisation and its parents.
	 *
	 * @return array<int, string> The holder UUIDs to widen by.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	public function holdersFor(OrganisationScopeTable $table, array $consumerOrgUuids): array {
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
	}//end holdersFor()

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
