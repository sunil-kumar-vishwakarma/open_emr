<?php
require("../globals.php");

use OpenEMR\Common\Acl\AclMain;

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 1);

// Admin-only access
if (!AclMain::aclCheckCore('admin', 'super')) {
	http_response_code(403);
	echo "<!DOCTYPE html><html><head><meta charset=\"UTF-8\"><title>Forbidden</title></head><body>";
	echo "<h2>403 - Forbidden</h2>";
	echo "<p>You do not have permission to access this page.</p>";
	echo "</body></html>";
	exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<title>Sync All Events (Admin)</title>
	<style>
		body { font-family: Arial, sans-serif; max-width: 900px; margin: 0 auto; padding: 20px; }
		h1 { margin-bottom: 8px; }
		p.desc { color: #444; margin-top: 0; }
		.form-row { display: flex; gap: 16px; align-items: center; margin: 12px 0; }
		label { font-weight: bold; }
		input[type="date"] { padding: 6px; }
		select, input[type="checkbox"] { padding: 6px; }
		button { background: #007bff; color: #fff; border: none; padding: 10px 16px; border-radius: 4px; cursor: pointer; }
		button:disabled { opacity: 0.6; cursor: not-allowed; }
		.result { margin-top: 20px; border: 1px solid #ddd; padding: 12px; border-radius: 4px; background: #fafafa; }
		pre { overflow: auto; background: #fff; padding: 12px; border: 1px solid #eee; }
		.row { display: flex; gap: 10px; align-items: center; }
		.badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; }
		.badge.ok { background: #e6ffed; color: #046b1a; border: 1px solid #b2f5c7; }
		.badge.warn { background: #fff8e1; color: #8a6d3b; border: 1px solid #ffe08a; }
		.badge.err { background: #ffe9e9; color: #8a2727; border: 1px solid #ffb3b3; }
		.small { color: #666; font-size: 12px; }
		hr { border: none; border-top: 1px solid #eee; margin: 16px 0; }
	</style>
</head>
<body>
	<h1>Sync All Events</h1>
	<p class="desc">Runs the bulk event synchronization. Admin access only.</p>

	<div class="form">
		<div class="form-row">
			<label for="only_unsynced">Only unsynced</label>
			<input type="checkbox" id="only_unsynced" checked />
		</div>
		<div class="form-row">
			<label for="from_date">From date</label>
			<input type="date" id="from_date" />
			<label for="to_date">To date</label>
			<input type="date" id="to_date" />
			<span class="small">Optional (uses event date)</span>
		</div>
		<div class="form-row">
			<button id="runBtn">Run Sync</button>
			<span id="status" class="small"></span>
		</div>
	</div>

	<div id="output" class="result" style="display:none">
		<div class="row">
			<div><strong>Result:</strong> <span id="resultFlag" class="badge"></span></div>
		</div>
		<div class="row">
			<div class="badge ok" id="statSynced">synced: 0</div>
			<div class="badge err" id="statFailed">failed: 0</div>
			<div class="badge" id="statProcessed">processed: 0</div>
		</div>
		<hr />
		<div>
			<strong>Warnings</strong>
			<pre id="warningsPre">[]</pre>
		</div>
		<div>
			<strong>Errors</strong>
			<pre id="errorsPre">[]</pre>
		</div>
		<div>
			<strong>Raw Response</strong>
			<pre id="rawPre">{}</pre>
		</div>
	</div>

	<script>
		function $(id){ return document.getElementById(id); }
		function setStatus(text){ $('status').textContent = text || ''; }
		function setResultBadge(success){
			const el = $('resultFlag');
			el.className = 'badge ' + (success ? 'ok' : 'err');
			el.textContent = success ? 'success' : 'partial/failure';
		}
		function pretty(obj){ try { return JSON.stringify(obj, null, 2); } catch(e){ return String(obj); } }

		$('runBtn').addEventListener('click', function(){
			const onlyUnsynced = $('only_unsynced').checked;
			const fromDate = ($('from_date').value || '').trim();
			const toDate = ($('to_date').value || '').trim();

			if (fromDate && toDate && fromDate > toDate) {
				alert('From date cannot be greater than To date.');
				return;
			}

			$('runBtn').disabled = true;
			setStatus('Running...');

			fetch('syncAllEvents.php', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					only_unsynced: !!onlyUnsynced,
					from_date: fromDate || null,
					to_date: toDate || null
				})
			})
			.then(async (res) => {
				let data = null;
				try { data = await res.json(); } catch(e){ data = { parse_error: e.message }; }
				$('output').style.display = 'block';
				setResultBadge(!!(data && data.success));
				const stats = (data && data.stats) || {};
				$('statSynced').textContent = 'synced: ' + (stats.synced || 0);
				$('statFailed').textContent = 'failed: ' + (stats.failed || 0);
				$('statProcessed').textContent = 'processed: ' + (stats.processed || 0);
				$('warningsPre').textContent = pretty((data && data.warnings) || []);
				$('errorsPre').textContent = pretty((data && data.errors) || []);
				$('rawPre').textContent = pretty(data);
				setStatus('');
			})
			.catch((err) => {
				$('output').style.display = 'block';
				setResultBadge(false);
				$('statSynced').textContent = 'synced: 0';
				$('statFailed').textContent = 'failed: 0';
				$('statProcessed').textContent = 'processed: 0';
				$('warningsPre').textContent = '[]';
				$('errorsPre').textContent = pretty([{ error: String(err) }]);
				$('rawPre').textContent = '{}';
				setStatus('Request failed');
			})
			.finally(() => { $('runBtn').disabled = false; });
		});
	</script>
</body>
</html>

