<?php

/**
 * FilesProvider — wraps FileService as an IntegrationProvider.
 *
 * Files use the magic-column storage strategy: the link to a file is
 * stored as a column on the OR object row (the per-object folder lives
 * under that path). The provider's `list()` enumerates that folder
 * via `FileService::getFilesForEntity()`.
 *
 * Mutation methods route through the existing FileController + share
 * pipeline for now (the umbrella's controller refactor in tasks 18-22
 * will consolidate). Throwing `NotImplementedException` here keeps the
 * provider honest about its current capabilities while still
 * satisfying the contract.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\BuiltinProviders
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\BuiltinProviders;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Exception\NotImplementedException;
use OCA\OpenRegister\Kernel\Contracts\Core\EntityFolderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderFindInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\CoreIntegrationProvider;
use OCP\IL10N;
use Psr\Container\ContainerInterface;

/**
 * Files integration provider — magic-column read path, mutation
 * deferred to controller refactor.
 */
class FilesProvider extends CoreIntegrationProvider {

	/**
	 * The container ids that may resolve an ObjectEntity-producing mapper, in order of preference.
	 *
	 * @var string[]
	 */
	private const MAPPER_CANDIDATES = [
		'\OCA\OpenRegister\Db\ObjectEntityMapper',
		MagicObjectFinderInterface::class,
		ObjectReaderFindInterface::class,
	];

	/**
	 * Accessors read from a Files node, each answering a row key named after its noun.
	 *
	 * @var string[]
	 */
	private const NODE_ACCESSORS = ['getId', 'getName', 'getPath', 'getMimetype', 'getSize', 'getMTime'];

	/**
	 * Constructor.
	 *
	 * @param EntityFolderInterface $fileService Lists an object's files.
	 * @param ContainerInterface $container DI container — used to
	 *                                      resolve an ObjectEntity-
	 *                                      producing mapper at call
	 *                                      time (the canonical mapper
	 *                                      varies across OR builds
	 *                                      — MagicMapper, through
	 *                                      Core's ObjectReaderFindInterface port).
	 * @param IL10N $l10n Localisation.
	 *
	 * @return void
	 */
	public function __construct(
		private EntityFolderInterface $fileService,
		private ContainerInterface $container,
		private IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Stable provider id used in routes and configs.
	 *
	 * @return string Stable provider identifier.
	 */
	#[\Override]
	public function getId(): string {
		return 'files';
	}//end getId()

	/**
	 * Translated, human-readable provider label.
	 *
	 * @return string Translated, human-readable provider label.
	 */
	#[\Override]
	public function getLabel(): string {
		return $this->l10n->t('Files');
	}//end getLabel()

	/**
	 * MDI icon name for the provider.
	 *
	 * @return string MDI icon name for the provider.
	 */
	#[\Override]
	public function getIcon(): string {
		return 'Paperclip';
	}//end getIcon()

	/**
	 * Storage strategy hint for the registry.
	 *
	 * @return string Storage strategy hint for the registry.
	 */
	#[\Override]
	public function getStorageStrategy(): string {
		return 'magic-column';
	}//end getStorageStrategy()

	/**
	 * List files linked to the given OR object.
	 *
	 * @param ObjectRef $ref The owning object: register, schema and uuid.
	 * @param array<string,mixed> $filters Reserved for future use.
	 *
	 * @return array<int,array<string,mixed>> Files rows.
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-12
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) IntegrationProviderInvoker calls list() by name with the RefIntegrationProvider shape.
	 */
	public function list(ObjectRef $ref, array $filters = []): array {
		return $this->readableFilesOf(objectId: $ref->id);
	}//end list()

	/**
	 * The files of an object the file-restriction guard lets the caller read.
	 *
	 * @param string $objectId Owning object uuid.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function readableFilesOf(string $objectId): array {
		try {
			$object = $this->resolveObject(objectId: $objectId);
			if ($object === null) {
				return [];
			}

			$nodes = $this->fileService->getFilesForEntity(entity: $object, sharedFilesOnly: false);
			$nodes = $this->container->get(FileReadRestrictionInterface::class)->readableNodes(nodes: $nodes);

			return $this->normalize(nodes: $nodes);
		} catch (\Throwable $e) {
			return [];
		}//end try
	}//end readableFilesOf()

	/**
	 * Resolve an ObjectEntity-shaped value by uuid via whichever mapper
	 * the host OR build exposes.
	 *
	 * @param string $objectId Object uuid.
	 *
	 * @return mixed|null ObjectEntity-shaped value, or null.
	 */
	private function resolveObject(string $objectId) {
		foreach (self::MAPPER_CANDIDATES as $candidate) {
			try {
				$mapper = $this->container->get($candidate);
				if (is_object($mapper) === true && method_exists($mapper, 'find') === true) {
					return $mapper->find($objectId);
				}
			} catch (\Throwable $e) {
				continue;
			}
		}

		return null;
	}//end resolveObject()

	/**
	 * Mutation routes via FileController for now; see class docblock.
	 *
	 * @param ObjectRef $ref The owning object: register, schema and uuid.
	 * @param array<string,mixed> $payload New linked-thing fields.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws NotImplementedException Always — write path consolidates
	 *                                 in tasks 18-22.
	 *
	 * @spec exclude NotImplemented write stub — Files writes still route through FileController;
	 *              the consolidated write path is owned by pluggable-integration-registry tasks 18-22, not this stub.
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) IntegrationProviderInvoker calls create() by name with the RefIntegrationProvider shape.
	 */
	public function create(ObjectRef $ref, array $payload): array {
		throw new NotImplementedException(
			message: 'FilesProvider write path delegates to FileController for now (umbrella tasks 18-22).'
		);
	}//end create()

	/**
	 * Convert a list of NC Node-shaped values into the array shape
	 * IntegrationProvider::list() promises.
	 *
	 * @param mixed $nodes Output from FileService::getFilesForEntity().
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function normalize($nodes): array {
		if (is_array($nodes) === false) {
			return [];
		}

		$rows = [];
		foreach ($nodes as $node) {
			$row = self::rowOf(node: $node);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end normalize()

	/**
	 * A node as a row: an array stays as it is, an object is read by its accessors, anything else is dropped.
	 *
	 * @param mixed $node A Files node, or an already built row.
	 *
	 * @return array<string,mixed>|null The row, or null when the node is neither.
	 */
	private static function rowOf(mixed $node): ?array {
		if (is_array($node) === true) {
			return $node;
		}

		if (is_object($node) === true) {
			return self::nodeRow(node: $node);
		}

		return null;
	}//end rowOf()

	/**
	 * A node's row: each accessor it has and that answers, keyed by the accessor's noun.
	 *
	 * @param object $node A Files node.
	 *
	 * @return array<string,mixed> The row.
	 */
	private static function nodeRow(object $node): array {
		$row = [];
		foreach (self::NODE_ACCESSORS as $accessor) {
			$answer = self::accessorAnswer(node: $node, accessor: $accessor);
			if ($answer !== []) {
				$row[lcfirst(substr($accessor, 3))] = $answer['value'];
			}
		}

		return $row;
	}//end nodeRow()

	/**
	 * What one accessor of a node answers.
	 *
	 * @param object $node     A Files node.
	 * @param string $accessor The accessor name.
	 *
	 * @return array{value?: mixed} The answer under `value`, or an empty array when the node lacks the accessor or it threw.
	 */
	private static function accessorAnswer(object $node, string $accessor): array {
		if (method_exists($node, $accessor) === false) {
			return [];
		}

		try {
			return ['value' => $node->{$accessor}()];
		} catch (\Throwable $e) {
			return [];
		}
	}//end accessorAnswer()
}//end class
