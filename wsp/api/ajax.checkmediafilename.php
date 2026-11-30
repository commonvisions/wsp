<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version 6.8
 * @lastchange 2019-01-22
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();


include $_SERVER['DOCUMENT_ROOT'].'/'.$_SESSION['wspvars']['wspbasediradd']."/".$_SESSION['wspvars']['wspbasedir'].'/data/include/globalvars.inc.php';
require $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$_SESSION['wspvars']['wspbasedir'].'/data/include/wsplang.inc.php';
require $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$_SESSION['wspvars']['wspbasedir']."/data/include/dbaccess.inc.php";
require $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$_SESSION['wspvars']['wspbasedir']."/data/include/ftpaccess.inc.php";
require $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$_SESSION['wspvars']['wspbasedir']."/data/include/funcs.inc.php";
require $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$_SESSION['wspvars']['wspbasedir']."/data/include/filesystemfuncs.inc.php";
include $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$_SESSION['wspvars']['wspbasedir']."/data/include/errorhandler.inc.php";
include $_SERVER['DOCUMENT_ROOT']."/".$_SESSION['wspvars']['wspbasediradd']."/".$_SESSION['wspvars']['wspbasedir']."/data/include/siteinfo.inc.php";

if (isset($_REQUEST['newfilename']) && trim($_REQUEST['newfilename'])!='' && isset($_REQUEST['orgfilename']) && trim($_REQUEST['orgfilename'])!=''):
	if (trim($_REQUEST['newfilename'])!=trim($_REQUEST['orgfilename'])):
		$newfilename = strtolower(removeSpecialChar(trim($_REQUEST['newfilename'])));
		$f_sql = "SELECT `mid` FROM `wspmedia` WHERE `mediafolder` = '".escapeSQL(trim($_REQUEST['filefolder']))."' AND `filename` = '".escapeSQL($newfilename)."'";
		$f_res = doSQL($f_sql);
		if ($f_res['num']>0):
			$newfilename = $newfilename."-".time();
		endif;
		echo $newfilename;
	endif;
endif;

// EOF ?>
