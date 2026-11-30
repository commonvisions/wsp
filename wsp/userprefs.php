<?php
/**
 * Userverwaltung
 * @author stefan@covi.de
 * @since 3.1
 * @version GIT
 * 
 * 2025-08-02
 * fixed bug on creating users with admin rights
 * 
 */

/* base includes ----------------------------- */
require ("./data/include/generichead.inc.php");
/* checkParamVar ----------------------------- */
$op = checkParamVar('op', '');
/* define actual system position ------------- */
$_SESSION['wspvars']['lockstat'] = '';
$_SESSION['wspvars']['menuposition'] = 'usermanagement';
$_SESSION['wspvars']['mgroup'] = 2;
$_SESSION['wspvars']['fpos'] = $_SERVER['PHP_SELF'];
$_SESSION['wspvars']['fposcheck'] = false;
$_SESSION['wspvars']['preventleave'] = false; // tells user, to save data before leaving page
/* second includes --------------------------- */
require ("./data/include/checkuser.inc.php");
require ("./data/include/errorhandler.inc.php");
require ("./data/include/siteinfo.inc.php");
/* define page specific vars ----------------- */

/* define page specific functions ------------ */
// update own password
if (isset($_POST['self_data'])) {
	if (trim($_POST['my_new_pass'])!="" && trim($_POST['my_act_pass'])==""):
		addWSPMsg('noticemsg', returnIntLang('usermanagement confirm passchange with old password', true));
	elseif (trim($_POST['my_new_pass'])!="" && trim($_POST['my_act_pass'])!=""):
		$actuser_sql = "SELECT `pass` FROM `restrictions` WHERE `rid` = ".intval($_SESSION['wspvars']['userid']);
		$actuser_res = doResultSQL($actuser_sql);
		if ($actuser_res!==false) {
            if (wspVerifyPassword($_POST['my_act_pass'], $actuser_res) && wspPreparePasswordStorage()) {
                $sql = "UPDATE `restrictions` SET `pass` = '".wspHashPassword($_POST['my_new_pass'])."' WHERE `rid` = ".intval($_SESSION['wspvars']['userid']);
                $res = doSQL($sql);
                if ($res['aff']==1) {
                    addWSPMsg('resultmsg', returnIntLang('usermanagement password succesfully changed', true));
                }
                else {
                    addWSPMsg('errormsg', returnIntLang('usermanagement password change db error', true));
                }
            }
            else {
                addWSPMsg('errormsg', returnIntLang('usermanagement false old pass', true));
            }
		}
	endif;
	if (intval($_POST['my_message_disable'])==1) {
		$sql = "UPDATE `restrictions` SET `disablenews` = 1 WHERE `rid` = ".intval($_SESSION['wspvars']['userid']);
		doSQL($sql);
		$_SESSION['wspvars']['disablenews'] = 1;
	}
    else {
		$sql = "UPDATE `restrictions` SET `disablenews` = 0 WHERE `rid` = ".intval($_SESSION['wspvars']['userid']);
		doSQL($sql);
		$_SESSION['wspvars']['disablenews'] = 0;
	}
	if (intval($_POST['my_save_session'])==1) {
		$sql = "UPDATE `restrictions` SET `saveprops` = 1 WHERE `rid` = ".intval($_SESSION['wspvars']['userid']);
		doSQL($sql);
		$_SESSION['wspvars']['saveprops'] = 1;
    }
	else {
		$sql = "UPDATE `restrictions` SET `saveprops` = 0 WHERE `rid` = ".intval($_SESSION['wspvars']['userid']);
		doSQL($sql);
		$_SESSION['wspvars']['saveprops'] = 0;
	}
}

// head der datei
include ("data/include/header.inc.php");
include ("data/include/wspmenu.inc.php");
?>

<div id="contentholder">
	<div class="card">
		<div class="card-header breadcrumb">
			<h1><?php echo implode(' » ', [
					returnIntLang('menu user', true),
					returnIntLang('selfmanagement headline')
			]); ?></h1>
		</div>
	</div>
	<div class="card">
		<div class="card-header">
			<?php echo returnIntLang('selfmanagement change userdata'); ?>
		</div>
		<div class="card-body" id="ownpass">
			<form id="frmuseredit">
			<?php
			$userdata_sql = "SELECT `user` FROM `restrictions` WHERE `rid` = ".intval($_SESSION['wspvars']['userid']);
			$userdata_res = doResultSQL($userdata_sql);
			if ($userdata_res!==false) { $my_act_username = $userdata_res; }
			?>
			<script>

			function checklengthpass(){
				if (document.getElementById('my_new_pass').value.length>7 || document.getElementById('my_new_pass').value.length==0) {
					$('#frmuseredit').submit(); return false;
				} 
				else {
					alert("Das Passwort muss min. 8 Zeichen enthalten");
				}
			}
				
			</script>
			<div class="row">
				<div class="col-6">
					<label>
						<?php echo returnIntLang('usermanagement newpass'); ?>
						<input name="my_new_pass" id="my_new_pass" type="password" class="form-control" />
					</label>
				</div>
				<div class="col-6">
					<label>
						<?php echo returnIntLang('usermanagement newpass repeat'); ?>
						<input id="my_new_pass_repeat" type="password" class="form-control" />
					</label>
				</div>
			</div>
			<div class="row">
				<div class="col-6">
					<label>
						<?php echo returnIntLang('usermanagement oldpass'); ?>
						<input name="my_act_pass" type="password" class="form-control" />
					</label>
				</div>
			</div>
			<div class="row">
				<div class="col-6">
					<label>
						<?php echo returnIntLang('usermanagement disable mailmessage'); ?>
						<input name="my_message_disable" type="hidden" value="0" />
						<input class="form-control" name="my_message_disable" type="checkbox" value="1" <?php if(isset($_SESSION['wspvars']['disablenews']) && $_SESSION['wspvars']['disablenews']==1) echo "checked='checked'"; ?> />
					</label>
				</div>
				<div class="col-6">
					<label>
						<?php echo returnIntLang('usermanagement save session'); ?>
						<input name="my_save_session" type="hidden" value="0" />
						<input class="form-control" name="my_save_session" type="checkbox" value="1" <?php if(isset($_SESSION['wspvars']['saveprops']) && $_SESSION['wspvars']['saveprops']==1) echo "checked='checked'"; ?> />
					</label>
				</div>
			</div>
			</form>
		</div>
		<div class="card-footer text-right">
			<a href="#" onclick="checklengthpass();" class="btn btn-success"><?php echo returnIntLang('usermanagement updateprops'); ?></a>
		</div>
	</div>
	<script type="text/javascript">
	<!--
	function checkForUnixNames(givenValue, checkedField, fieldName) {
		var tempValue = '';
		var errorCount = 0;
		for (g=0; g<givenValue.length; g++) {
			if (givenValue[g] < "0" || givenValue[g] > "9") {
				if (givenValue[g] < "a" || givenValue[g] > "z") {
					if (givenValue[g] < "A" || givenValue[g] > "Z") {
						if (givenValue[g] != "." && givenValue[g] != "_") {
							errorCount++;
							}
						else {
							tempValue += givenValue[g];
							}
						}
					else {
						tempValue += givenValue[g];
						}
					}
				else {
					tempValue += givenValue[g];
					}
				}
			else {
				tempValue += givenValue[g];
				}
			}
		if (errorCount > 0) {
			alert ("Bitte verwenden Sie im Feld '" + fieldName + "' nur Buchstaben ('a-z'), Zahlen ('0-9'), Punkt ('.') und/oder Unterstrich '_'");
			document.getElementById(checkedField).value = tempValue;
			return false;
			}
		else {
			return true;
			}
		}
		
		function checklengthuser(){
		
			if(document.getElementById('new_username').value.length>2){
				if (checkForUnixNames(document.getElementById('new_username').value, 'new_username', 'Username')) {
					if(document.getElementById('new_realname').value.length>1){
						if(document.getElementById('new_email').value.length>8){
							document.getElementById('frmcreateuser').submit();
							return false;
							}
						else{
							alert("<?php echo returnIntLang('usermanagement new user setup email', false); ?>");
							return false;
							}
						document.getElementById('frmcreateuser').submit(); return false;
						return false;
						}
					else{
						alert("<?php echo returnIntLang('usermanagement new user setup real name', false); ?>");
						return false;
						}
					document.getElementById('frmcreateuser').submit(); return false;
					return false;
					}
				}
			else {
				alert("<?php echo returnIntLang('usermanagement new username too short', false); ?>");
				return false;
				}
			}
	-->
	</script>
</div>
<?php require ("./data/include/footer.inc.php"); ?>
<!-- EOF -->