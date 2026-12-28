<?php

/**
 * Decidiq Voting History Controller
 *
 * The rounds a member voted in, as JSON or a CSV download.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Service\VotingHistoryRows;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Same access rule as the statistics: the member, an admin or the body's chair.
 *
 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
 */
class VotingHistoryController extends VotingBehaviourController {

	/**
	 * The votes a participant cast in the closed rounds of a governance body, as JSON or, with
	 * `format=csv`, as a CSV download.
	 *
	 * @param string $participantId    The participant UUID
	 * @param string $governanceBodyId The governance body UUID (query parameter)
	 * @param string $format           `json` (default) or `csv`
	 *
	 * @return JSONResponse|DataDisplayResponse The rows, the CSV text, or a refusal.
	 *
	 * @spec openspec/specs/member-voting-behaviour-tracking/spec.md
	 */
	#[NoAdminRequired]
	public function getHistory(string $participantId, string $governanceBodyId='', string $format='json'): JSONResponse|DataDisplayResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthorized'], self::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->accessRefusal(participantId: $participantId, uid: $user->getUID());
		if ($refusal !== null) {
			return $refusal;
		}

		if ($governanceBodyId === '') {
			return new JSONResponse(['message' => 'governanceBodyId required'], self::STATUS_BAD_REQUEST);
		}

		try {
			$rows = $this->behaviourService->getHistory(participantId: $participantId, governanceBodyId: $governanceBodyId);
		} catch (DoesNotExistException) {
			return $this->notFoundRefusal();
		}

		if ($format === 'csv') {
			return new DataDisplayResponse(
				(new VotingHistoryRows())->toCsv(rows: $rows),
				self::STATUS_OK,
				['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="voting-history.csv"']
			);
		}

		return new JSONResponse(['results' => $rows, 'total' => count($rows)]);
	}//end getHistory()
}//end class
