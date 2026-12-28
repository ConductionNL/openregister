<?php

/**
 * ShaclAttachJob: attach a large shapes document in the background.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\Shacl\ShaclAttachPending;
use OCA\OpenRegister\Service\Shacl\ShapeAttachment;
use OCA\OpenRegister\Service\Shacl\ShapesSource;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * Parsing the whole 7 MB GGM shapes file takes about 15 seconds and 160 MB
 * (measured 27 Dec 2026), too long for a request. A document over 1 MiB is
 * therefore attached here: the job fetches it again (the fetcher's cache
 * answers), slices it and stores the slice through the schema update path.
 * The pending record says "preparing" until then, and carries the refusal
 * when the attach fails.
 *
 * Arguments: `schemaId`, `url`, and optionally `provider`, `reference`,
 * `userId` and `mode`.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclAttachJob extends QueuedJob
{

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory          $time       The clock.
	 * @param ShapesSource          $sources    Fetches the document.
	 * @param ShapeAttachment       $attachment Slices and stores it.
	 * @param SchemaMapperInterface $schemas    Loads the schema.
	 * @param ShaclAttachPending    $pending    The "preparing" state.
	 * @param LoggerInterface       $logger     The logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ShapesSource $sources,
		private readonly ShapeAttachment $attachment,
		private readonly SchemaMapperInterface $schemas,
		private readonly ShaclAttachPending $pending,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Attach the document named in the arguments.
	 *
	 * @param mixed $argument The job arguments.
	 *
	 * @return void
	 */
	#[\Override]
	protected function run($argument): void {
		if (is_array($argument) === false || isset($argument['schemaId'], $argument['url']) === false) {
			$this->logger->error(message: '[ShaclAttachJob] Missing schemaId or url in the job arguments', context: ['argument' => $argument]);
			return;
		}

		$schemaId = (int) $argument['schemaId'];
		try {
			$document = $this->sources->fromUrl(
				url: (string) $argument['url'],
				providerId: self::optional(argument: $argument, key: 'provider'),
				reference: self::optional(argument: $argument, key: 'reference')
			);
			$schema   = $this->schemas->find(id: $schemaId, _rbac: false, _multitenancy: false);
			$this->attachment->attach(
				schema: $schema,
				document: $document,
				userId: self::optional(argument: $argument, key: 'userId'),
				mode: self::optional(argument: $argument, key: 'mode')
			);
			$this->pending->clear(schemaId: $schemaId);
		} catch (ShaclConfigurationException | SchemaFetchException $refusal) {
			$this->pending->failed(
				schemaId: $schemaId,
				code: self::codeOf(refusal: $refusal),
				message: $refusal->getMessage(),
				detail: self::detailOf(refusal: $refusal)
			);
		} catch (\Throwable $failure) {
			$this->logger->error(message: '[ShaclAttachJob] The shapes could not be attached', context: ['schemaId' => $schemaId, 'exception' => $failure]);
			$this->pending->failed(
				schemaId: $schemaId,
				code: 'shapes_attach_failed',
				message: 'The shapes could not be attached; the server log has the reason.'
			);
		}//end try
	}//end run()

	/**
	 * An optional string argument.
	 *
	 * @param array<string, mixed> $argument The arguments.
	 * @param string               $key      The key.
	 *
	 * @return string|null The value, or null.
	 */
	private static function optional(array $argument, string $key): ?string {
		$value = ($argument[$key] ?? null);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end optional()

	/**
	 * The refusal's code.
	 *
	 * @param ShaclConfigurationException|SchemaFetchException $refusal The refusal.
	 *
	 * @return string The code.
	 */
	private static function codeOf(ShaclConfigurationException|SchemaFetchException $refusal): string {
		if ($refusal instanceof SchemaFetchException) {
			return $refusal->errorCode;
		}

		return $refusal->getErrorCode();
	}//end codeOf()

	/**
	 * The refusal's detail.
	 *
	 * @param ShaclConfigurationException|SchemaFetchException $refusal The refusal.
	 *
	 * @return array<string, mixed> The detail.
	 */
	private static function detailOf(ShaclConfigurationException|SchemaFetchException $refusal): array {
		if ($refusal instanceof SchemaFetchException) {
			return array_diff_key($refusal->detail, ['previous' => true]);
		}

		return $refusal->getDetail();
	}//end detailOf()
}//end class
