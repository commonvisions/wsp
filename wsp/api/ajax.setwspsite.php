<?php
/**
 * @author stefan@covi.de
 * @since 6.1
 * @version GIT
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();


if (isset($_REQUEST['site'])):
	$_SESSION['wspvars']['site'] = intval($_REQUEST['site']);
endif;
