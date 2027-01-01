<?php

/**
 * The answer to an entity-relations PATCH that passed the write check.
 *
 * Records the decision the body carries (decision 197) and answers with the
 * relation, masked for the caller. Under `decider` ownership a decision someone
 * else took answers 403 `decision-owned` (REQ-ROD-001); invalid input answers
 * 400; anything else is logged and answers 500.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 *       "A PATCH /api/entity-relations/{id} endpoint MUST exist with a decision-only field whitelist"
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Service\Decision\DecisionOwnedException;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityInterface;
use OCA\OpenRegister\Service\Decision\RelationDecisionServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Takes an entity-relation decision and turns the outcome into a response.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationDecisionAnswer {

	/**
	 * Constructor.
	 *
	 * @param RelationDecisionServiceInterface $relationDecisions  Takes the decision as its own object.
	 * @param DecisionVisibilityInterface      $decisionVisibility Masks a decision the caller may not see.
	 * @param LoggerInterface                  $logger             Structured log sink.
	 */
	public function __construct(
		private readonly RelationDecisionServiceInterface $relationDecisions,
		private readonly DecisionVisibilityInterface $decisionVisibility,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the decision the body carries and answer with the updated relation.
	 *
	 * @param EntityRelationPatch  $patch The relation, its id and the acting user.
	 * @param array<string, mixed> $body  The request's JSON body fields.
	 *
	 * @return JSONResponse 200 with the relation, or 403 / 400 / 500.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function answer(EntityRelationPatch $patch, array $body): JSONResponse {
		try {
			$decided = $this->relationDecisions->decide(relation: $patch->relation, body: $body, actor: $patch->user);
		} catch (\Throwable $e) {
			return $this->decisionFailure(error: $e, relationId: $patch->id);
		}

		$data = $decided['relation']->jsonSerialize();
		$data['decisionRecord'] = $decided['decision']?->jsonSerialize();
		// The caller just took this decision, so it is theirs to see; masked
		// all the same so no relation leaves OpenRegister unfiltered.
		$data = $this->decisionVisibility->present(relation: $decided['relation'], userId: $patch->user->getUID(), serialised: $data);

		return new JSONResponse(data: $data, statusCode: Http::STATUS_OK);
	}//end answer()


	/**
	 * The response for a decision that could not be taken: 403 when someone
	 * else owns it, 400 on invalid input, 500 (logged) on anything else.
	 *
	 * @param \Throwable $error      What the decision service threw.
	 * @param int        $relationId Relation row id.
	 *
	 * @return JSONResponse The error response.
	 */
	private function decisionFailure(\Throwable $error, int $relationId): JSONResponse {
		if ($error instanceof DecisionOwnedException) {
			return new JSONResponse(data: $error->getRefusal(), statusCode: Http::STATUS_FORBIDDEN);
		}

		if ($error instanceof CustomValidationException) {
			return new JSONResponse(
				data: ['error' => $error->getMessage(), 'details' => $error->getErrors()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $this->internalError(error: $error, relationId: $relationId);
	}//end decisionFailure()


	/**
	 * Log an unexpected decision failure and answer 500.
	 *
	 * @param \Throwable $error      What the decision service threw.
	 * @param int        $relationId Relation row id.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function internalError(\Throwable $error, int $relationId): JSONResponse {
		$this->logger->error(
			message: '[EntityRelationsController] PATCH failed: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'relation_id' => $relationId, 'error' => $error->getMessage()]
		);
		return new JSONResponse(data: ['error' => 'internal_error'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end internalError()
}//end class
