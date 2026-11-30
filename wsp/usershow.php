<?php
/**
 * @author stefan@covi.de
 * @since 3.1
 * @version GIT
 * 
 * 2025-02-11
 * fixed bug with undefined $wspvars['usevar']
 * 
 */

/* start session ----------------------------- */
require_once __DIR__ . '/data/include/requestsecurity.inc.php';
wspStartSession();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    wspRejectForeignRequest();
}
/* base includes ----------------------------- */
require ("./data/include/usestat.inc.php");
require ("./data/include/globalvars.inc.php");
/* first includes ---------------------------- */
require ("./data/include/wsplang.inc.php");
require ("./data/include/dbaccess.inc.php");
require ("./data/include/funcs.inc.php");
/* checkParamVar ----------------------------- */

/* define actual system position ------------- */
$_SESSION['wspvars']['menuposition'] = "usershow";
$_SESSION['wspvars']['lockstat'] = ''; // beschreibt als string, ob hier eine rechte-sperre vorliegt
$_SESSION['wspvars']['mgroup'] = 2; // aktive menuegruppe
$_SESSION['wspvars']['fpos'] = $_SERVER['PHP_SELF']; // fuer den eintrag im logfile sowie die entsprechende ueberpruefung der fposcheck
$_SESSION['wspvars']['fposcheck'] = false;
$_SESSION['wspvars']['preventleave'] = false;
/* second includes --------------------------- */
require ("./data/include/checkuser.inc.php");
if ((int) ($_SESSION['wspvars']['usertype'] ?? 0) !== 1) {
    http_response_code(403);
    exit;
}
require ("./data/include/errorhandler.inc.php");
require ("./data/include/siteinfo.inc.php");
/* define page specific vars ----------------- */

/* define page specific functions ------------ */
if (isset($_POST['op']) && $_POST['op']=="setfree"):
	if (isset($_POST['setfree'])):
		for ($f=0;$f<count($_POST['setfree']);$f++):
			doSQL("DELETE FROM security WHERE `sid` = ".intval($_POST['setfree'][$f]));
		endfor;
	endif;
endif;

// head der datei

include ("./data/include/header.inc.php");
include ("./data/include/wspmenu.inc.php");
?>

<div id="contentholder">
	<fieldset class="text"><h1><?php echo returnIntLang('loginstat headline'); ?></h1></fieldset>
	<fieldset>
		<legend><strong><?php echo returnIntLang('loginstat servertime'); ?> <?php echo date("Y-m-d H:i:s"); ?></strong></legend>
	<form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" name="setfreeform" id="setfreeform">
	<table class="datatable table table-striped" id="logstat" data-order="[[1, &quot;asc&quot;]]">
		<thead>
			<tr>
				<th><?php echo returnIntLang('loginstat user'); ?></th>
				<th><?php echo returnIntLang('loginstat last'); ?></th>
				<th><?php echo returnIntLang('loginstat pos'); ?></th>
			</tr>
		</thead>
		<tbody></tbody>
	</table>
	<input name="usevar" type="hidden" value="<?php echo ($wspvars['usevar'] ?? ''); ?>" />
	<input name="op" type="hidden" value="setfree" />
	</form>
	</fieldset>
	<fieldset class="options">
		<p><button type="submit" form="setfreeform" class="btn btn-success"><?php echo returnIntLang('loginstat logoff marked button'); ?></button></p>
	</fieldset>
</div>

<script language="JavaScript" type="text/javascript">

$('#logstat').one('init.dt', function (_event, settings) {
	const table = new $.fn.DataTable.Api(settings);
	const selectedSessions = () => table.rows().nodes().toArray().flatMap(
		row => Array.from(row.querySelectorAll('input[name="setfree[]"]:checked'))
	);

	$('#setfreeform').on('submit', function () {
		for (const checkbox of selectedSessions()) {
			if (!this.contains(checkbox)) {
				$('<input>', { type: 'hidden', name: checkbox.name, value: checkbox.value }).appendTo(this);
			}
		}
	});

	function refreshLogstat() {
		$.post('api/ajax.updatelogstat.php').done(function (html) {
			const selected = new Set(selectedSessions().map(checkbox => checkbox.value));
			const body = document.createElement('tbody');
			body.innerHTML = html;
			for (const checkbox of body.querySelectorAll('input[name="setfree[]"]')) {
				checkbox.checked = selected.has(checkbox.value);
			}
			table.clear().rows.add(Array.from(body.rows)).draw(false);
		}).always(function () {
			setTimeout(refreshLogstat, 30000);
		});
	}

	refreshLogstat();
});
	
</script>

<?php 

@include ("./data/include/footer.inc.php"); 
