<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version 6.8
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();


$wspdir = str_replace("//", "/", str_replace("//", "/", $_SERVER['DOCUMENT_ROOT']."/".($_SESSION['wspvars']['wspbasediradd'] ?? "")."/".($_SESSION['wspvars']['wspbasedir'] ?? "")));

require $wspdir.'/data/include/globalvars.inc.php';
require $wspdir.'/data/include/wsplang.inc.php';
require_once $wspdir.'/data/include/funcs.inc.php';
require_once $wspdir.'/data/include/dbaccess.inc.php';

$msg_sql = "UPDATE `wspmsg` SET `read` = 1 WHERE `id` = ".intval($_POST['msgid'] ?? 0)
    . ' AND `targetuid` = ' . intval($_SESSION['wspvars']['userid']);
$msg_res = doSQL($msg_sql);
