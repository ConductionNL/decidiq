/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The cell-widget registry passed to CnAppRoot: a column's `widget` id names one.
 * `speaking-deadline` is the registration deadline warning on the speaking requests
 * overview (REQ-INS-010); `voting-participation` is the participation of a voting
 * round in the voting round list (REQ-RBD-004).
 */

import SpeakingRequestDeadlineCell from './SpeakingRequestDeadlineCell.vue'
import VotingParticipationCell from './VotingParticipationCell.vue'

export default {
	'speaking-deadline': SpeakingRequestDeadlineCell,
	'voting-participation': VotingParticipationCell,
}
