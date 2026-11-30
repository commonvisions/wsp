<?php
/**
 * @author stefan@covi.de
 * @since 6.0
 * @version 6.8
 * @lastchange 2019-01-19
 */

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';
wspRequireAjaxSession();


if (isset($_REQUEST['tabname'])):
	if (isset($_REQUEST['tabstatus']) && $_REQUEST['tabstatus']=='none'):
		$_SESSION['opentabs'][$_REQUEST['tabname']] = 'display: block;';
	else:
		$_SESSION['opentabs'][$_REQUEST['tabname']] = 'display: none;';
	endif;
endif;
// EOF ?>
