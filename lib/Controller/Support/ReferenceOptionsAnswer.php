<?php

/**
 * OpenRegister ReferenceOptionsAnswer
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;


use Closure;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Schemas\ReferenceFilterException;
use OCA\OpenRegister\Service\Schemas\ReferenceOptionsReaderInterface;
use OCA\OpenRegister\Service\Schemas\ReferenceOptionsReaders;
use OCA\OpenRegister\Service\Schemas\ReferencePick;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Answers which objects a reference field may offer, given the record and its draft.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class ReferenceOptionsAnswer {
	/**
	 * The plan reader.
	 *
	 * @var ReferenceOptionsReaderInterface
	 */
	private readonly ReferenceOptionsReaderInterface $reader;

	/**
	 * Reads the stored record and searches the referenced schema.
	 *
	 * @var ReferenceOptionsSources
	 */
	private readonly ReferenceOptionsSources $sources;

	/**
	 * Hold the request and the services.
	 *
	 * @param IRequest                  $request The request.
	 * @param LoggerInterface           $logger  The logger.
	 * @param Closure                   $lookup  Reads the stored record of an ask.
	 * @param ObjectOperationsInterface $search  Searches the referenced schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function __construct(
		private readonly IRequest $request,
		LoggerInterface $logger,
		Closure $lookup,
		ObjectOperationsInterface $search,
	) {
		$this->reader  = ReferenceOptionsReaders::create();
		$this->sources = new ReferenceOptionsSources(logger: $logger, lookup: $lookup, search: $search, reader: $this->reader);
	}//end __construct()

	/**
	 * The options for a property of this schema.
	 *
	 * @param ReferenceOptionsAsk $ask    The record and property.
	 * @param Schema              $schema The record's schema.
	 *
	 * @return JSONResponse The options, or why there are none.
	 *
	 * A lookup that matches several records propagates its exception to the caller.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function answer(ReferenceOptionsAsk $ask, Schema $schema): JSONResponse {
		$record = $this->withDraft(record: $this->sources->storedRecord(ask: $ask));

		try {
			$plan = $this->reader->plan(schema: $schema, pick: new ReferencePick(property: $ask->property, record: $record));
		} catch (ReferenceFilterException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: 422);
		}

		if ($this->reader->isAnswerable(plan: $plan) === false) {
			return $this->awaitingChoice(plan: $plan);
		}

		if (is_string(($plan['target']['schema'] ?? null)) === false) {
			return new JSONResponse(data: ['message' => sprintf('\'%s\' does not name a schema to read options from.', $ask->property)], statusCode: 422);
		}

		return $this->searched(ask: $ask, plan: $plan);
	}//end answer()

	/**
	 * The record with the caller's unsaved draft laid over it.
	 *
	 * @param array<string, mixed> $record The stored data.
	 *
	 * @return array<string, mixed> The data the choices depend on.
	 */
	private function withDraft(array $record): array {
		$draft = $this->request->getParam('_draft');
		if (is_array($draft) === true) {
			return array_merge($record, $draft);
		}

		return $record;
	}//end withDraft()

	/**
	 * The answer while the field another one depends on has no value yet.
	 *
	 * @param array<string, mixed> $plan The reader's plan.
	 *
	 * @return JSONResponse No options, naming what to choose first.
	 */
	private function awaitingChoice(array $plan): JSONResponse {
		$message = sprintf('Choose %s first; there are no options until then.', implode(' and ', $plan['needs']));

		return new JSONResponse(
			data: ['results' => [], 'total' => 0, 'needs' => $plan['needs'], 'filter' => $plan['filter'], 'message' => $message]
		);
	}//end awaitingChoice()

	/**
	 * The options found in the referenced schema.
	 *
	 * @param ReferenceOptionsAsk  $ask  The record and property.
	 * @param array<string, mixed> $plan The reader's plan.
	 *
	 * @return JSONResponse The options, or a 500 when the search failed.
	 */
	private function searched(ReferenceOptionsAsk $ask, array $plan): JSONResponse {
		$options = $this->sources->options(
			ask: $ask,
			plan: $plan,
			limit: $this->request->getParam('_limit'),
			offset: $this->request->getParam('_offset')
		);
		if ($options === null) {
			return new JSONResponse(data: ['message' => 'The options for this field could not be read.'], statusCode: 500);
		}

		$options['filtered'] = $plan['filtered'];
		$options['filter'] = $plan['filter'];
		$options['needs'] = [];

		return new JSONResponse(data: $options);
	}//end searched()
}//end class
