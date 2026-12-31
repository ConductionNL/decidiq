<?php
/**
 * Fullscreen public projector page for a voting round (REQ-LVP-001, REQ-LVP-002).
 *
 * @spec openspec/specs/live-voting-projection/spec.md
 */

/** @var array<string,mixed> $_ */
/** @var \OCP\IL10N $l */
$nonce = \OC::$server->getContentSecurityPolicyNonceManager()->getNonce();
$stateUrl = \OC::$server->getURLGenerator()->linkToRoute(
	'decidiq.projection.publicState',
	['id' => $_['id']],
);
$labels = [
	'for' => $l->t('For'),
	'against' => $l->t('Against'),
	'abstain' => $l->t('Abstain'),
	'tie' => $l->t('Tie'),
	'closed' => $l->t('Voting closed'),
	'elapsed' => $l->t('Elapsed'),
	'missing' => $l->t('Voting round not found.'),
];
?>
<!DOCTYPE html>
<html lang="<?php p($l->getLanguageCode()); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php p($l->t('Live vote')); ?></title>
	<style nonce="<?php p($nonce); ?>">
		body { margin: 0; min-height: 100vh; background: var(--color-main-background, #fff); color: var(--color-main-text, #222); font-family: system-ui, sans-serif; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
		h1 { font-size: 3rem; margin: 0 2rem 1rem; }
		.tiles { display: flex; gap: 2rem; margin: 2rem; }
		.tile { min-width: 14rem; padding: 2rem; border: 4px solid var(--color-border, #ccc); border-radius: 1rem; background: var(--color-background-dark, #eee); }
		.tile.lead { border-color: var(--color-primary-element, #0082c9); background: var(--color-primary-element, #0082c9); color: var(--color-primary-element-text, #fff); }
		.tile .count { font-size: 5rem; font-weight: bold; }
		.tile .label { font-size: 1.75rem; }
		.meta { font-size: 1.5rem; }
	</style>
</head>
<body>
	<h1 id="title" data-testid="projection-title"></h1>
	<div class="tiles" role="status" aria-live="polite">
		<div class="tile" id="tile-for" data-testid="projection-tile-for"><div class="count"></div><div class="label"><?php p($labels['for']); ?></div></div>
		<div class="tile" id="tile-against" data-testid="projection-tile-against"><div class="count"></div><div class="label"><?php p($labels['against']); ?></div></div>
		<div class="tile" id="tile-abstain" data-testid="projection-tile-abstain"><div class="count"></div><div class="label"><?php p($labels['abstain']); ?></div></div>
	</div>
	<p class="meta" id="tie" data-testid="projection-tie" hidden><?php p($labels['tie']); ?></p>
	<p class="meta" id="elapsed" data-testid="projection-elapsed"></p>
	<script nonce="<?php p($nonce); ?>">
		(function () {
			var url = <?php echo json_encode($stateUrl, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
			var labels = <?php echo json_encode($labels, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
			var openedAt = null;
			var isOpen = true;
			function pad(n) { return (n < 10 ? '0' : '') + n; }
			function tick() {
				if (!openedAt) { return; }
				var s = Math.max(0, Math.floor((Date.now() - openedAt) / 1000));
				document.getElementById('elapsed').textContent = isOpen
					? labels.elapsed + ': ' + pad(Math.floor(s / 60)) + ':' + pad(s % 60)
					: labels.closed;
			}
			function render(state) {
				document.getElementById('title').textContent = state.motionTitle || '';
				var counts = { 'for': state.votesFor, 'against': state.votesAgainst, 'abstain': state.votesAbstain };
				var lead = state.preselectedOption || null;
				Object.keys(counts).forEach(function (key) {
					var tile = document.getElementById('tile-' + key);
					tile.querySelector('.count').textContent = counts[key];
					tile.className = 'tile' + (lead === key ? ' lead' : '');
				});
				var total = counts['for'] + counts.against + counts.abstain;
				document.getElementById('tie').hidden = !(lead === null && total > 0);
				openedAt = state.openedAt ? Date.parse(state.openedAt) : null;
				isOpen = state.isOpen !== false;
				tick();
			}
			function poll() {
				fetch(url, { headers: { Accept: 'application/json' }, credentials: 'omit' })
					.then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
					.then(render)
					.catch(function () { document.getElementById('title').textContent = labels.missing; });
			}
			poll();
			setInterval(poll, 3000);
			setInterval(tick, 1000);
		})();
	</script>
</body>
</html>
