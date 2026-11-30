<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version GIT
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();

	$wspdir = str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".($_SESSION['wspvars']['wspbasediradd'] ?? "")."/".($_SESSION['wspvars']['wspbasedir'] ?? "")));
	
	require $wspdir.'/data/include/globalvars.inc.php';
	require $wspdir.'/data/include/wsplang.inc.php';
	require_once $wspdir."/data/include/dbaccess.inc.php";
	if (file_exists($wspdir."/data/include/ftpaccess.inc.php")) require $wspdir."/data/include/ftpaccess.inc.php";
	require_once $wspdir."/data/include/funcs.inc.php";
	require $wspdir."/data/include/filesystemfuncs.inc.php";
	require $wspdir."/data/include/errorhandler.inc.php";
	require $wspdir."/data/include/siteinfo.inc.php";

	if (isset($_POST) && isset($_POST['subdirto']) && isset($_POST['newdirname'])) {
		$subdirto = str_replace("//", "/", str_replace("//", "/", str_replace(".", "", $_POST['subdirto'])));
		$newdirname = trim(str_replace("//", "/", str_replace("//", "/", $subdirto."/".urltext(str_replace(".", "", $_POST['newdirname'])))));
		$mediatype = trim($_POST['mediatype']);
	}

	if (!empty($newdirname)) {
        $base = wspRequireMediaFolder($subdirto);
        if (wspRequireMediaFolder($newdirname) !== $base || $mediatype !== basename($base)) {
            wspForbid();
        }
		$ftp = doFTP();
		if ($ftp) {
			if (ftp_mkdir($ftp, str_replace("//", "/", str_replace("//", "/", $_SESSION['wspvars']['ftpbasedir']."/".$newdirname)))):
				$sql = "INSERT INTO `wspmedia` SET `mediatype` = '".$mediatype."', `mediafolder` = '".escapeSQL(rtrim($newdirname, "/") . "/")."', `filefolder` = '".escapeSQL("/" . trim(substr($newdirname, strlen($base)), "/") . "/")."', lastchange = ".time();
				doSQL($sql);
				echo true;
			else:
				echo false;
			endif;
			ftp_close($ftp);
		} else {
			if (mkdir($_SERVER['DOCUMENT_ROOT'] . '/' . ($_SESSION['wspvars']['wspbasediradd'] ?? '') . '/' . $newdirname, 0755, true)) {
				$sql = "INSERT INTO `wspmedia` SET `mediatype` = '".$mediatype."', `mediafolder` = '".escapeSQL(rtrim($newdirname, "/") . "/")."', `filefolder` = '".escapeSQL("/" . trim(substr($newdirname, strlen($base)), "/") . "/")."', lastchange = ".time();
				doSQL($sql);
				echo true;
			} else {
				echo false;
			}
		}
	}


// EOF ?>
